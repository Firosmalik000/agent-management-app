<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ImprovementService
{
    public function hasTable(): bool
    {
        return Schema::hasTable('ai_improvement_proposals');
    }

    public function list(int $owner): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        return DB::table('ai_improvement_proposals')
            ->where('user_id', $owner)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'target_type' => $row->target_type,
                'target_ref' => $row->target_ref,
                'title' => $row->title,
                'rationale' => $row->rationale,
                'evidence_summary' => json_decode($row->evidence_summary_json ?? '{}', true) ?: [],
                'proposed_change' => json_decode($row->proposed_change_json ?? '{}', true) ?: [],
                'policy_version' => (int) $row->policy_version,
                'status' => $row->status,
                'approved_at' => $row->approved_at,
                'created_at' => $row->created_at,
            ])
            ->all();
    }

    /**
     * Derive controlled policy proposals strictly from measured execution evidence (never synthetic scores).
     */
    public function generateFromEvidence(int $owner): array
    {
        abort_unless($this->hasTable(), 409, 'Run pending intelligence migrations before generating proposals.');

        $created = [];
        $nextVersion = ((int) DB::table('ai_improvement_proposals')->where('user_id', $owner)->max('policy_version')) + 1;

        if (Schema::hasTable('ai_skill_evaluations')) {
            $lowSkills = DB::table('ai_skill_evaluations as e')
                ->join('ai_skills as s', 's.id', '=', 'e.skill_id')
                ->where('e.user_id', $owner)
                ->selectRaw('s.id as skill_id, s.slug, COUNT(*) as runs, AVG(e.quality_score) as avg_score, SUM(CASE WHEN e.outcome = "failed" THEN 1 ELSE 0 END) as fails')
                ->groupBy('s.id', 's.slug')
                ->havingRaw('AVG(e.quality_score) < 70 OR SUM(CASE WHEN e.outcome = "failed" THEN 1 ELSE 0 END) > 0')
                ->get();

            foreach ($lowSkills as $row) {
                $exists = DB::table('ai_improvement_proposals')
                    ->where('user_id', $owner)
                    ->where('target_type', 'skill')
                    ->where('target_ref', $row->slug)
                    ->where('status', 'pending_approval')
                    ->exists();
                if ($exists) {
                    continue;
                }
                $id = (string) Str::uuid();
                DB::table('ai_improvement_proposals')->insert([
                    'id' => $id,
                    'user_id' => $owner,
                    'target_type' => 'skill',
                    'target_ref' => $row->slug,
                    'title' => "Review skill '{$row->slug}' based on observed failures/score",
                    'rationale' => sprintf('Observed %d evaluation(s), avg score %.1f, failures %d. Requires owner approval before disabling or adjusting priority.', $row->runs, (float) $row->avg_score, (int) $row->fails),
                    'evidence_summary_json' => json_encode(['runs' => (int) $row->runs, 'avg_score' => round((float) $row->avg_score, 1), 'failures' => (int) $row->fails], JSON_THROW_ON_ERROR),
                    'proposed_change_json' => json_encode(['action' => 'review_or_disable_skill', 'skill_id' => $row->skill_id], JSON_THROW_ON_ERROR),
                    'policy_version' => $nextVersion++,
                    'status' => 'pending_approval',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $created[] = $id;
            }
        }

        if (Schema::hasTable('ai_routing_decisions')) {
            $failedRoutes = DB::table('ai_routing_decisions')
                ->where('user_id', $owner)
                ->whereIn('outcome', ['failed', 'rate_limited'])
                ->selectRaw('selected_model_key, COUNT(*) as fail_count')
                ->groupBy('selected_model_key')
                ->havingRaw('COUNT(*) >= 2')
                ->get();

            foreach ($failedRoutes as $route) {
                $modelKey = $route->selected_model_key ?: 'unknown';
                $exists = DB::table('ai_improvement_proposals')
                    ->where('user_id', $owner)
                    ->where('target_type', 'routing_policy')
                    ->where('target_ref', $modelKey)
                    ->where('status', 'pending_approval')
                    ->exists();
                if ($exists) {
                    continue;
                }
                $id = (string) Str::uuid();
                DB::table('ai_improvement_proposals')->insert([
                    'id' => $id,
                    'user_id' => $owner,
                    'target_type' => 'routing_policy',
                    'target_ref' => $modelKey,
                    'title' => "Shift fallback preference away from '{$modelKey}'",
                    'rationale' => sprintf('Observed %d failed or rate-limited routing decisions on %s.', $route->fail_count, $modelKey),
                    'evidence_summary_json' => json_encode(['model_key' => $modelKey, 'failed_decisions' => (int) $route->fail_count], JSON_THROW_ON_ERROR),
                    'proposed_change_json' => json_encode(['action' => 'downshift_reasoning_or_deprioritize', 'model_key' => $modelKey], JSON_THROW_ON_ERROR),
                    'policy_version' => $nextVersion++,
                    'status' => 'pending_approval',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $created[] = $id;
            }
        }

        return $this->list($owner);
    }

    public function decide(int $owner, string $proposalId, string $decision): array
    {
        abort_unless($this->hasTable(), 409, 'Proposal tables unavailable.');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($owner, $proposalId, $decision) {
            $proposal = DB::table('ai_improvement_proposals')
                ->where('id', $proposalId)
                ->where('user_id', $owner)
                ->lockForUpdate()
                ->first();
            abort_unless($proposal, 404);
            abort_unless($proposal->status === 'pending_approval', 409, 'Proposal already settled.');

            $nextStatus = $decision === 'reject' ? 'rejected' : 'applied';
            $change = json_decode($proposal->proposed_change_json ?? '{}', true) ?: [];

            if ($decision === 'approve' && $proposal->target_type === 'skill' && ! empty($change['skill_id']) && Schema::hasTable('ai_skills')) {
                DB::table('ai_skills')->where('id', $change['skill_id'])->where('user_id', $owner)->update([
                    'enabled' => false,
                    'updated_at' => now(),
                ]);
            }

            DB::table('ai_improvement_proposals')->where('id', $proposalId)->update([
                'status' => $nextStatus,
                'approved_at' => $decision === 'approve' ? now() : null,
                'updated_at' => now(),
            ]);

            return $this->list($owner);
        });
    }
}
