<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Combos
{
    public const STRATEGIES = [
        'explicit',
        'ordered_priority',
        'capability',
        'quality',
        'efficiency',
        'availability',
        'adaptive',
    ];

    public const REASONING_MODES = ['auto', 'manual', 'economy', 'quality'];

    public const COST_POLICIES = ['zero_paid_fallback', 'local_only'];

    public function hasTable(): bool
    {
        return Schema::hasTable('ai_combos');
    }

    /** @return list<array<string, mixed>> */
    public function templates(): array
    {
        return [
            ['template_key' => 'adaptive', 'name' => 'Adaptive Intelligence', 'description' => 'Balances availability, verified outcomes, and context budget automatically.', 'strategy' => 'adaptive', 'reasoning_mode' => 'auto', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'economy', 'name' => 'Economy Intelligence', 'description' => 'Prefers lighter reasoning and efficient models to preserve quota.', 'strategy' => 'efficiency', 'reasoning_mode' => 'economy', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'maximum_quality', 'name' => 'Maximum Quality Intelligence', 'description' => 'Selects highest supported reasoning and verified capable routes.', 'strategy' => 'quality', 'reasoning_mode' => 'quality', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'software_engineering', 'name' => 'Software Engineering', 'description' => 'Routes code tasks to authorized Codex or Antigravity workspace models.', 'strategy' => 'capability', 'reasoning_mode' => 'auto', 'required_capabilities' => ['text', 'code'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'creative', 'name' => 'Creative Intelligence', 'description' => 'Prioritizes expressive text synthesis with balanced reasoning.', 'strategy' => 'capability', 'reasoning_mode' => 'auto', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'deep_research', 'name' => 'Deep Research', 'description' => 'Uses higher reasoning depth and ordered fallback across verified models.', 'strategy' => 'quality', 'reasoning_mode' => 'quality', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'data_analysis', 'name' => 'Data Analysis', 'description' => 'Structured analysis requiring code and high reasoning accuracy.', 'strategy' => 'capability', 'reasoning_mode' => 'auto', 'required_capabilities' => ['text', 'code'], 'cost_policy' => 'zero_paid_fallback'],
            ['template_key' => 'custom', 'name' => 'Custom Combo', 'description' => 'Explicit ordered route with custom fallback and reasoning preferences.', 'strategy' => 'ordered_priority', 'reasoning_mode' => 'manual', 'required_capabilities' => ['text'], 'cost_policy' => 'zero_paid_fallback'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listing(int $owner): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        return DB::table('ai_combos')
            ->where('user_id', $owner)
            ->orderByDesc('enabled')
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'template_key' => $row->template_key,
                'description' => $row->description,
                'strategy' => $row->strategy,
                'primary_model_id' => $row->primary_model_id,
                'fallback_model_ids' => json_decode($row->fallback_model_ids ?? '[]', true) ?: [],
                'account_id' => $row->account_id,
                'reasoning_mode' => $row->reasoning_mode,
                'reasoning_effort' => $row->reasoning_effort,
                'required_capabilities' => json_decode($row->required_capabilities ?? '[]', true) ?: [],
                'cost_policy' => $row->cost_policy,
                'context_budget' => (int) $row->context_budget,
                'enabled' => (bool) $row->enabled,
            ])
            ->all();
    }

    public function save(int $owner, array $data, ?string $id = null): string
    {
        abort_unless($this->hasTable(), 422, 'Combos table requires database migration.');

        return DB::transaction(function () use ($owner, $data, $id) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            if ($id !== null) {
                abort_unless(DB::table('ai_combos')->where('id', $id)->where('user_id', $owner)->exists(), 404);
            } else {
                abort_if(DB::table('ai_combos')->where('user_id', $owner)->count() >= 100, 422, 'Combo limit reached.');
            }

            if (! empty($data['primary_model_id'])) {
                abort_unless(DB::table('ai_models')->where('id', $data['primary_model_id'])->where('user_id', $owner)->exists(), 422, 'Invalid primary model.');
            }
            if (! empty($data['account_id'])) {
                abort_unless(DB::table('ai_accounts')->where('id', $data['account_id'])->where('user_id', $owner)->exists(), 422, 'Invalid account.');
            }

            $payload = [
                'name' => $data['name'],
                'template_key' => $data['template_key'] ?? 'custom',
                'description' => $data['description'] ?? null,
                'strategy' => $data['strategy'],
                'primary_model_id' => ! empty($data['primary_model_id']) ? $data['primary_model_id'] : null,
                'fallback_model_ids' => json_encode(array_values($data['fallback_model_ids'] ?? []), JSON_THROW_ON_ERROR),
                'account_id' => ! empty($data['account_id']) ? $data['account_id'] : null,
                'reasoning_mode' => $data['reasoning_mode'],
                'reasoning_effort' => ! empty($data['reasoning_effort']) ? $data['reasoning_effort'] : null,
                'required_capabilities' => json_encode(array_values($data['required_capabilities'] ?? ['text']), JSON_THROW_ON_ERROR),
                'cost_policy' => $data['cost_policy'] ?? 'zero_paid_fallback',
                'context_budget' => (int) ($data['context_budget'] ?? 8000),
                'enabled' => (bool) ($data['enabled'] ?? true),
                'updated_at' => now(),
            ];

            if ($id === null) {
                $newId = (string) Str::uuid();
                DB::table('ai_combos')->insert($payload + ['id' => $newId, 'user_id' => $owner, 'created_at' => now()]);

                return $newId;
            }

            DB::table('ai_combos')->where('id', $id)->update($payload);

            return $id;
        });
    }

    public function duplicate(int $owner, string $id): string
    {
        abort_unless($this->hasTable(), 422, 'Combos table requires database migration.');
        $existing = DB::table('ai_combos')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($existing, 404);
        $newId = (string) Str::uuid();
        DB::table('ai_combos')->insert([
            'id' => $newId,
            'user_id' => $owner,
            'name' => mb_substr($existing->name.' (Copy)', 0, 120),
            'template_key' => $existing->template_key,
            'description' => $existing->description,
            'strategy' => $existing->strategy,
            'primary_model_id' => $existing->primary_model_id,
            'fallback_model_ids' => $existing->fallback_model_ids,
            'account_id' => $existing->account_id,
            'reasoning_mode' => $existing->reasoning_mode,
            'reasoning_effort' => $existing->reasoning_effort,
            'required_capabilities' => $existing->required_capabilities,
            'cost_policy' => $existing->cost_policy,
            'context_budget' => $existing->context_budget,
            'enabled' => $existing->enabled,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $newId;
    }

    public function delete(int $owner, string $id): void
    {
        abort_unless($this->hasTable(), 422, 'Combos table requires database migration.');
        $deleted = DB::table('ai_combos')->where('id', $id)->where('user_id', $owner)->delete();
        abort_unless($deleted > 0, 404);
    }
}
