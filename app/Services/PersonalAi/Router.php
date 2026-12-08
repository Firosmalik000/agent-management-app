<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deterministic Universal Resource Router & Controlled Cross-Provider Failover.
 * Never performs model inference or rotates accounts to circumvent quotas.
 */
class Router
{
    public function hasDecisionTable(): bool
    {
        return Schema::hasTable('ai_routing_decisions');
    }

    /**
     * Decide route + reasoning effort deterministically from verified pools and policies.
     *
     * @param  array{
     *   model_id?: ?string,
     *   combo_id?: ?string,
     *   reasoning_effort?: ?string,
     *   intelligence_mode?: string,
     *   deterministic_only?: bool,
     *   exclude_model_ids?: list<string>,
     *   exclude_families?: list<string>,
     *   conversation_id?: ?string,
     *   task_id?: ?string,
     *   fallback_from_task_id?: ?string
     * }  $input
     * @return array<string, mixed>
     */
    public function decide(int $owner, array $input): array
    {
        if (! empty($input['deterministic_only'])) {
            return [
                'id' => null,
                'requires_ai' => false,
                'selected_agent' => 'deterministic_local',
                'selected_model' => null,
                'selected_model_key' => null,
                'selected_account_ref' => null,
                'reasoning_effort' => null,
                'strategy' => 'deterministic',
                'explanation' => 'Handled locally by deterministic tooling without consuming AI quota.',
                'fallback_candidates' => [],
            ];
        }

        $resources = new Resources;
        $combos = new Combos;
        $models = collect($resources->models($owner));
        $accounts = collect($resources->accounts($owner))->keyBy('id');

        $combo = null;
        if (! empty($input['combo_id']) && $combos->hasTable()) {
            $combo = collect($combos->listing($owner))->firstWhere('id', $input['combo_id']);
            if (! $combo || ! $combo['enabled']) {
                throw ValidationException::withMessages(['combo_id' => 'Selected combo is unavailable or disabled.']);
            }
        }

        $strategy = $combo['strategy'] ?? (! empty($input['model_id']) ? 'explicit' : 'availability');
        $costPolicy = $combo['cost_policy'] ?? 'zero_paid_fallback';
        $requiredCaps = $combo['required_capabilities'] ?? ['text'];
        $excludedIds = $input['exclude_model_ids'] ?? [];
        $excludedFamilies = $input['exclude_families'] ?? [];

        // Explicit pinned model takes precedence unless excluded by failover.
        if (! empty($input['model_id']) && ! in_array($input['model_id'], $excludedIds, true)) {
            $explicit = $resources->selection($owner, $input['model_id']);
            if ($explicit) {
                $effort = $this->chooseReasoning($explicit, $combo, $input['reasoning_effort'] ?? null, $input['intelligence_mode'] ?? 'adaptive', $accounts->get($explicit['account_id'] ?? ''));

                return $this->finalize($owner, $input, $combo, $explicit, $effort, $strategy, $accounts, 'Explicitly selected verified model.');
            }
        }

        // Filter candidates strictly by verified adapter, capability, cost policy, and non-exhausted account status.
        $candidates = $models->filter(function ($m) use ($excludedIds, $excludedFamilies, $requiredCaps, $costPolicy, $accounts) {
            if (! $m['selectable']) {
                return false;
            }
            if (in_array($m['id'], $excludedIds, true) || in_array($m['family'], $excludedFamilies, true)) {
                return false;
            }
            if ($costPolicy === 'local_only' && $m['family'] !== 'local') {
                return false;
            }
            if ($requiredCaps && array_diff($requiredCaps, $m['capability_list'] ?? [])) {
                return false;
            }
            $account = $m['account_id'] ? $accounts->get($m['account_id']) : null;
            if ($account && in_array($account['availability'] ?? '', ['rate_limited', 'exhausted', 'auth_revoked'], true)) {
                return false;
            }

            return true;
        })->values();

        $ranked = null;
        if ($candidates->isEmpty()) {
            // Fall back to existing pinned baseline if no pool model matched and not excluded.
            $default = $resources->selection($owner, null);
            if ($default && ! in_array($default['id'], $excludedIds, true) && ! in_array($default['family'], $excludedFamilies, true)) {
                $effort = $this->chooseReasoning($default, $combo, $input['reasoning_effort'] ?? null, $input['intelligence_mode'] ?? 'adaptive', null);

                return $this->finalize($owner, $input, $combo, $default, $effort, $strategy, $accounts, 'Used default verified execution baseline.');
            }

            return [
                'id' => null,
                'requires_ai' => true,
                'selected_agent' => 'blocked',
                'selected_model' => null,
                'selected_model_key' => null,
                'selected_account_ref' => null,
                'reasoning_effort' => null,
                'strategy' => $strategy,
                'explanation' => 'No compatible verified model or non-rate-limited route is currently available.',
                'fallback_candidates' => [],
            ];
        }

        $preferredOrder = $combo ? array_values(array_filter(array_merge([$combo['primary_model_id'] ?? null], $combo['fallback_model_ids'] ?? []))) : [];
        if ($preferredOrder && $strategy === 'ordered_priority') {
            $ranked = $candidates->sortBy(function ($m) use ($preferredOrder) {
                $idx = array_search($m['id'], $preferredOrder, true);

                return $idx === false ? 999 : $idx;
            })->values()->all();
        } else {
            $ranked = $this->rankCandidates($owner, $candidates->all(), $strategy, $accounts->all(), $preferredOrder);
        }
        $chosen = $ranked[0];
        $effort = $this->chooseReasoning($chosen, $combo, $input['reasoning_effort'] ?? null, $input['intelligence_mode'] ?? 'adaptive', $accounts->get($chosen['account_id'] ?? ''));
        $reason = $combo ? "Routed via combo '{$combo['name']}' ({$strategy})." : "Routed deterministically ({$strategy}).";

        return $this->finalize($owner, $input, $combo, $chosen, $effort, $strategy, $accounts, $reason, array_slice($ranked, 1, 3));
    }

    /**
     * Controlled cross-provider continuation after terminal failure or rate limit.
     * Never replays unknown/active work or rotates accounts to bypass limits.
     *
     * @return array<string, mixed>
     */
    public function planFailover(int $owner, string $taskId, ?string $gitSummary = null): array
    {
        $task = DB::table('ai_tasks')->where('id', $taskId)->where('user_id', $owner)->first();
        abort_unless($task, 404);
        abort_if(in_array($task->status, ['pending', 'claimed', 'running', 'unknown'], true), 409, 'Only settled failed or interrupted tasks can transition to a handover.');

        $settings = json_decode($task->execution_settings ?? '{}', true) ?? [];
        $failedModelId = $settings['model_id'] ?? null;
        $failedProvider = $settings['provider'] ?? 'openai-codex';
        $failedFamily = $failedProvider === 'openai-codex' ? 'openai_codex' : $failedProvider;

        $decision = $this->decide($owner, [
            'combo_id' => $task->combo_id ?? null,
            'exclude_model_ids' => $failedModelId ? [$failedModelId] : [],
            'exclude_families' => [$failedFamily],
            'conversation_id' => $task->conversation_id,
            'fallback_from_task_id' => $task->id,
        ]);

        $latestCheckpoint = DB::table('ai_task_checkpoints')->where('task_id', $task->id)->orderByDesc('revision')->value('summary');
        $checkpoint = [
            'original_task_id' => $task->id,
            'conversation_id' => $task->conversation_id,
            'original_agent' => $settings['agent'] ?? 'hermes',
            'original_model' => $settings['model'] ?? 'gpt-6-sol',
            'failure_status' => $task->status,
            'failure_reason' => is_string($latestCheckpoint) ? mb_substr($latestCheckpoint, 0, 240) : 'rate_limited_or_failed',
            'partial_output_preserved' => (bool) $task->partial_text,
            'git_summary' => $gitSummary,
            'recovery_instructions' => 'Continue only unfinished work from this structured checkpoint without replaying completed edits.',
            'created_at' => now()->toIso8601String(),
        ];

        if (($decision['selected_agent'] ?? 'blocked') === 'blocked' || ! $decision['selected_model']) {
            if (Schema::hasColumn('ai_tasks', 'handover_checkpoint')) {
                DB::table('ai_tasks')->where('id', $task->id)->update(['handover_checkpoint' => json_encode($checkpoint, JSON_THROW_ON_ERROR)]);
            }

            return [
                'handed_over' => false,
                'status' => 'blocked_no_alternative',
                'checkpoint' => $checkpoint,
                'decision' => $decision,
            ];
        }

        $chosen = $decision['selected_model'];
        $newTaskId = (string) Str::uuid();
        $handoverObjective = "[CHECKPOINT HANDOVER FROM {$task->id}]\n"
            .'Original objective: '.mb_substr($task->objective, 0, 5000)."\n"
            .($task->partial_text ? 'Completed partial output: '.mb_substr($task->partial_text, 0, 1200)."\n" : '')
            .($gitSummary ? 'Workspace Git status: '.mb_substr($gitSummary, 0, 800)."\n" : '')
            .'Continue unfinished work cleanly on '.$chosen['model_key'].'.';

        $providerKey = $chosen['family'] === 'openai_codex' ? 'openai-codex' : $chosen['family'];

        DB::transaction(function () use ($owner, $task, $newTaskId, $handoverObjective, $chosen, $decision, $checkpoint, $providerKey) {
            $row = [
                'id' => $newTaskId,
                'user_id' => $owner,
                'submission_key' => 'handover-'.$task->id.'-'.substr($newTaskId, 0, 8),
                'objective' => mb_substr($handoverObjective, 0, 9500),
                'status' => 'pending',
                'conversation_id' => $task->conversation_id,
                'execution_device_id' => $task->execution_device_id,
                'execution_settings' => json_encode([
                    'model_id' => $chosen['id'],
                    'context_budget' => $chosen['context_budget'] ?? 8000,
                    'agent' => $decision['selected_agent'],
                    'provider' => $providerKey,
                    'model' => $chosen['model_key'],
                    'reasoning_effort' => $decision['reasoning_effort'],
                    'account_id' => $chosen['account_id'] ?? null,
                    'tools' => [],
                    'paid_fallback' => false,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumns('ai_tasks', ['combo_id', 'routing_decision_id', 'handover_checkpoint'])) {
                $row['combo_id'] = $task->combo_id ?? null;
                $row['routing_decision_id'] = $decision['id'];
                $row['handover_checkpoint'] = json_encode($checkpoint, JSON_THROW_ON_ERROR);
            }
            DB::table('ai_tasks')->insert($row);

            if ($task->conversation_id) {
                $seq = (int) DB::table('ai_messages')->where('conversation_id', $task->conversation_id)->max('sequence');
                DB::table('ai_messages')->insert([
                    ['id' => (string) Str::uuid(), 'conversation_id' => $task->conversation_id, 'task_id' => $newTaskId, 'sequence' => ++$seq, 'role' => 'user', 'content' => 'Continue unfinished work via '.$chosen['name'].' (checkpoint handover).', 'created_at' => now(), 'updated_at' => now()],
                    ['id' => (string) Str::uuid(), 'conversation_id' => $task->conversation_id, 'task_id' => $newTaskId, 'sequence' => ++$seq, 'role' => 'assistant', 'content' => null, 'created_at' => now(), 'updated_at' => now()],
                ]);
            }
        });

        return [
            'handed_over' => true,
            'status' => 'queued_handover',
            'new_task_id' => $newTaskId,
            'checkpoint' => $checkpoint,
            'decision' => $decision,
        ];
    }

    /** @param list<array<string, mixed>> $candidates */
    private function rankCandidates(int $owner, array $candidates, string $strategy, array $accounts, array $preferredOrder = []): array
    {
        $history = $this->hasDecisionTable()
            ? DB::table('ai_routing_decisions')->where('user_id', $owner)->where('outcome', 'succeeded')->selectRaw('selected_model_key, COUNT(*) as wins')->groupBy('selected_model_key')->pluck('wins', 'selected_model_key')->all()
            : [];

        usort($candidates, function ($a, $b) use ($strategy, $accounts, $history, $preferredOrder) {
            return $this->score($b, $strategy, $accounts, $history, $preferredOrder) <=> $this->score($a, $strategy, $accounts, $history, $preferredOrder);
        });

        return $candidates;
    }

    private function score(array $model, string $strategy, array $accounts, array $history, array $preferredOrder = []): int
    {
        $score = 0;
        if ($preferredOrder) {
            $idx = array_search($model['id'], $preferredOrder, true);
            if ($idx !== false) {
                $score += max(0, 200 - ($idx * 30));
            }
        }
        if (! empty($model['favorite'])) {
            $score += 15;
        }
        if (! empty($model['is_default'])) {
            $score += 10;
        }
        $avail = $model['availability'] ?? 'not_verified';
        $score += match ($avail) {
            'available' => 100,
            'rate_limited_last_probe' => 10,
            default => 0,
        };
        $acct = $model['account_id'] ? ($accounts[$model['account_id']] ?? null) : null;
        if ($acct && isset($acct['usage_snapshot']['primary']['remaining_percent'])) {
            $rem = (int) $acct['usage_snapshot']['primary']['remaining_percent'];
            if ($strategy === 'availability' || $strategy === 'adaptive') {
                $score += $rem;
            }
        }
        if ($strategy === 'quality') {
            $score += count($model['reasoning_effort_list'] ?? []) * 10;
            $score += (int) (($model['context_budget'] ?? 0) / 500);
        } elseif ($strategy === 'efficiency') {
            $score += in_array('low', $model['reasoning_effort_list'] ?? [], true) ? 30 : 0;
        } elseif ($strategy === 'adaptive') {
            $score += min(50, ((int) ($history[$model['model_key']] ?? 0)) * 5);
        }

        return $score;
    }

    private function chooseReasoning(array $model, ?array $combo, ?string $requested, string $intelligenceMode, ?array $account): ?string
    {
        $supported = $model['reasoning_effort_list'] ?? [];
        if (! $supported) {
            return $model['default_reasoning_effort'] ?? null;
        }
        $mode = $combo['reasoning_mode'] ?? 'auto';
        $manual = $requested ?: ($combo['reasoning_effort'] ?? null);

        if ($manual && in_array($manual, $supported, true)) {
            return $manual;
        }
        if ($mode === 'economy' || $intelligenceMode === 'economy') {
            return $supported[0];
        }
        if ($mode === 'quality' || $intelligenceMode === 'maximum_quality') {
            return $supported[count($supported) - 1];
        }
        // Adaptive/auto: downshift effort when short-window remaining quota is tight (<20%).
        $remaining = $account['usage_snapshot']['primary']['remaining_percent'] ?? null;
        if ($remaining !== null && $remaining < 20) {
            return $supported[0];
        }

        return in_array('medium', $supported, true) ? 'medium' : ($model['default_reasoning_effort'] ?? $supported[0]);
    }

    private function finalize(int $owner, array $input, ?array $combo, array $chosen, ?string $effort, string $strategy, $accounts, string $explanation, array $fallbacks = []): array
    {
        $surface = $chosen['execution_surface'] ?? Resources::EXECUTION_KEY;
        $agent = match ($surface) {
            Resources::CODEX_CLI_KEY => 'codex_cli',
            Resources::ANTIGRAVITY_CLI_KEY => 'antigravity_cli',
            default => 'hermes',
        };
        $acct = $chosen['account_id'] ? $accounts->get($chosen['account_id']) : null;
        $decisionId = null;

        if ($this->hasDecisionTable()) {
            $decisionId = (string) Str::uuid();
            DB::table('ai_routing_decisions')->insert([
                'id' => $decisionId,
                'user_id' => $owner,
                'task_id' => $input['task_id'] ?? null,
                'conversation_id' => $input['conversation_id'] ?? null,
                'combo_id' => $combo['id'] ?? null,
                'selected_agent' => $agent,
                'selected_model_key' => $chosen['model_key'],
                'selected_account_ref' => $acct['external_ref'] ?? $acct['id'] ?? null,
                'reasoning_effort' => $effort,
                'strategy' => $strategy,
                'requires_ai' => true,
                'explanation' => mb_substr($explanation, 0, 500),
                'fallback_from_task_id' => $input['fallback_from_task_id'] ?? null,
                'created_at' => now(),
            ]);
        }

        return [
            'id' => $decisionId,
            'requires_ai' => true,
            'selected_agent' => $agent,
            'selected_model' => $chosen,
            'selected_model_key' => $chosen['model_key'],
            'selected_account_ref' => $acct['external_ref'] ?? $acct['id'] ?? null,
            'reasoning_effort' => $effort,
            'strategy' => $strategy,
            'explanation' => $explanation,
            'fallback_candidates' => array_map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'model_key' => $m['model_key']], $fallbacks),
        ];
    }
}
