<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Skills
{
    public function hasTable(): bool
    {
        return Schema::hasTable('ai_skills');
    }

    public function hasEvaluationTable(): bool
    {
        return Schema::hasTable('ai_skill_evaluations');
    }

    public function list(int $owner): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        return DB::table('ai_skills')
            ->where('user_id', $owner)
            ->orderByDesc('enabled')
            ->orderByDesc('usage_count')
            ->orderBy('slug')
            ->get()
            ->map(fn ($row) => $this->serialize($row))
            ->all();
    }

    public function syncFromDiscovery(int $owner, array $discovered): array
    {
        abort_unless($this->hasTable(), 409, 'Run pending intelligence migrations before syncing skills.');

        return DB::transaction(function () use ($owner, $discovered) {
            $now = now();
            foreach ($discovered as $item) {
                $slug = mb_substr(trim((string) ($item['slug'] ?? '')), 0, 120);
                $ecosystem = mb_substr(trim((string) ($item['source_ecosystem'] ?? 'local')), 0, 48);
                if ($slug === '' || $ecosystem === '') {
                    continue;
                }
                $existing = DB::table('ai_skills')
                    ->where('user_id', $owner)
                    ->where('slug', $slug)
                    ->where('source_ecosystem', $ecosystem)
                    ->first();

                $payload = [
                    'name' => mb_substr((string) ($item['name'] ?? $slug), 0, 160),
                    'description' => isset($item['description']) ? mb_substr((string) $item['description'], 0, 500) : null,
                    'source_path' => isset($item['source_path']) ? mb_substr((string) $item['source_path'], 0, 500) : null,
                    'category' => mb_substr((string) ($item['category'] ?? 'specialist'), 0, 48),
                    'instructions_excerpt' => isset($item['instructions_excerpt']) ? mb_substr((string) $item['instructions_excerpt'], 0, 1000) : null,
                    'trigger_keywords_json' => json_encode(array_values(array_slice($item['trigger_keywords'] ?? [], 0, 24)), JSON_THROW_ON_ERROR),
                    'updated_at' => $now,
                ];

                if ($existing) {
                    DB::table('ai_skills')->where('id', $existing->id)->update($payload);
                } else {
                    DB::table('ai_skills')->insert($payload + [
                        'id' => (string) Str::uuid(),
                        'user_id' => $owner,
                        'slug' => $slug,
                        'source_ecosystem' => $ecosystem,
                        'enabled' => true,
                        'usage_count' => 0,
                        'success_count' => 0,
                        'created_at' => $now,
                    ]);
                }
            }

            return $this->list($owner);
        });
    }

    public function toggle(int $owner, string $id): array
    {
        abort_unless($this->hasTable(), 409, 'Run pending intelligence migrations first.');
        $row = DB::table('ai_skills')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($row, 404);

        DB::table('ai_skills')->where('id', $id)->update([
            'enabled' => ! (bool) $row->enabled,
            'updated_at' => now(),
        ]);

        return $this->serialize(DB::table('ai_skills')->where('id', $id)->first());
    }

    public function matchForObjective(int $owner, string $objective, int $limit = 3): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        $skills = DB::table('ai_skills')
            ->where('user_id', $owner)
            ->where('enabled', true)
            ->get();

        preg_match_all('/[a-z0-9][a-z0-9_-]{2,}/', strtolower($objective), $matches);
        $terms = array_unique($matches[0] ?? []);
        if (! $terms) {
            return [];
        }

        $ranked = [];
        $seenSlug = [];
        foreach ($skills as $row) {
            $slugTerms = preg_split('/[-_]/', strtolower($row->slug)) ?: [];
            $keywords = json_decode($row->trigger_keywords_json ?? '[]', true) ?: [];
            $slugHits = count(array_intersect($terms, $slugTerms));
            $kwHits = count(array_intersect($terms, $keywords));
            $score = ($slugHits * 3) + $kwHits;
            if ($score <= 0) {
                continue;
            }
            if (isset($seenSlug[$row->slug])) {
                continue;
            }
            $seenSlug[$row->slug] = true;
            $ranked[] = ['score' => $score + ((int) ($row->avg_quality_score ?? 0) / 100), 'row' => $row];
        }

        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($item) => $this->serialize($item['row']), array_slice($ranked, 0, $limit));
    }

    /**
     * Phase 8 evidence-based skill/workflow evaluation tracking (never mutates skill files autonomously).
     */
    public function recordEvaluation(int $owner, array $data): array
    {
        abort_unless($this->hasEvaluationTable(), 409, 'Run pending intelligence migrations before recording evaluations.');

        $id = (string) Str::uuid();
        $score = max(0, min(100, (int) ($data['quality_score'] ?? 0)));
        $outcomeCandidate = $data['outcome'] ?? 'passed';
        $outcome = in_array($outcomeCandidate, ['passed', 'failed', 'partial', 'blocked'], true)
            ? $outcomeCandidate
            : 'passed';

        DB::transaction(function () use ($owner, $id, $data, $score, $outcome) {
            $skillId = $data['skill_id'] ?? null;
            if ($skillId) {
                $skill = DB::table('ai_skills')->where('id', $skillId)->where('user_id', $owner)->lockForUpdate()->first();
                abort_unless($skill, 404);
                $newUsage = (int) $skill->usage_count + 1;
                $newSuccess = (int) $skill->success_count + ($outcome === 'passed' ? 1 : 0);
                $prevTotal = ((int) ($skill->avg_quality_score ?? $score)) * (int) $skill->usage_count;
                $avg = (int) round(($prevTotal + $score) / max(1, $newUsage));
                DB::table('ai_skills')->where('id', $skillId)->update([
                    'usage_count' => $newUsage,
                    'success_count' => $newSuccess,
                    'avg_quality_score' => $avg,
                    'last_used_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('ai_skill_evaluations')->insert([
                'id' => $id,
                'user_id' => $owner,
                'skill_id' => $skillId,
                'workflow_id' => $data['workflow_id'] ?? null,
                'workflow_step_id' => $data['workflow_step_id'] ?? null,
                'task_id' => $data['task_id'] ?? null,
                'outcome' => $outcome,
                'quality_score' => $score,
                'notes' => isset($data['notes']) ? mb_substr((string) $data['notes'], 0, 500) : null,
                'evidence_json' => json_encode($data['evidence'] ?? [], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return (array) DB::table('ai_skill_evaluations')->where('id', $id)->first();
    }

    public function evaluations(int $owner): array
    {
        if (! $this->hasEvaluationTable()) {
            return [];
        }

        return DB::table('ai_skill_evaluations as e')
            ->leftJoin('ai_skills as s', 's.id', '=', 'e.skill_id')
            ->where('e.user_id', $owner)
            ->orderByDesc('e.created_at')
            ->limit(30)
            ->get(['e.id', 'e.skill_id', 's.slug as skill_slug', 'e.workflow_id', 'e.outcome', 'e.quality_score', 'e.notes', 'e.created_at'])
            ->all();
    }

    private function serialize(object $row): array
    {
        return [
            'id' => $row->id,
            'slug' => $row->slug,
            'name' => $row->name,
            'description' => $row->description,
            'source_ecosystem' => $row->source_ecosystem,
            'category' => $row->category,
            'instructions_excerpt' => $row->instructions_excerpt,
            'trigger_keywords' => json_decode($row->trigger_keywords_json ?? '[]', true) ?: [],
            'enabled' => (bool) $row->enabled,
            'usage_count' => (int) $row->usage_count,
            'success_count' => (int) $row->success_count,
            'avg_quality_score' => $row->avg_quality_score !== null ? (int) $row->avg_quality_score : null,
            'last_used_at' => $row->last_used_at,
        ];
    }
}
