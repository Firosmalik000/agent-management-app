<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Resources
{
    public const EXECUTION_KEY = 'hermes_codex_text';

    public const CODEX_CLI_KEY = 'codex_exec_cli';

    public const ANTIGRAVITY_CLI_KEY = 'antigravity_cli';

    public function hasPoolColumns(): bool
    {
        return Schema::hasColumns('ai_accounts', ['external_ref', 'email', 'plan_type', 'auth_status', 'availability', 'is_default', 'usage_snapshot', 'last_synced_at'])
            && Schema::hasColumns('ai_models', ['account_id', 'reasoning_efforts', 'default_reasoning_effort', 'execution_surface', 'favorite']);
    }

    public function catalog(): array
    {
        return [
            'openai_codex' => ['label' => 'OpenAI Codex', 'auth_methods' => ['local_oauth'], 'contract' => 'Official Codex CLI & App Server OAuth profiles. Supports Hermes bounded text and controlled workspace Codex CLI.'],
            'google_antigravity' => ['label' => 'Google Antigravity', 'auth_methods' => ['local_oauth', 'not_verified'], 'contract' => 'Official local Antigravity (`agy`) runtime and model catalog. Preserves existing local authentication, skills, and MCP configuration.'],
            'gemini' => ['label' => 'Gemini', 'auth_methods' => ['local_api_key'], 'contract' => 'Provider-specific local credentials; connector adapter not verified. No API activation or paid execution.'],
            'local' => ['label' => 'Local models', 'auth_methods' => ['local_service'], 'contract' => 'Local Ollama / LM Studio discovery via loopback. Execution adapter not verified in this baseline.'],
            'custom' => ['label' => 'Other provider', 'auth_methods' => ['not_verified'], 'contract' => 'Metadata only until a dedicated adapter and security/cost contract are verified.'],
        ];
    }

    public function providers(int $owner): array
    {
        $catalog = $this->catalog();

        return DB::table('ai_providers')->where('user_id', $owner)->orderBy('name')->limit(100)->get()
            ->map(fn ($p) => (array) $p + ['auth_methods' => $catalog[$p->family]['auth_methods'],
                'contract' => $catalog[$p->family]['contract'], 'connection' => $p->registry_key === self::EXECUTION_KEY ? 'rate_limited_last_probe' : 'not_verified',
                'support' => $p->registry_key === self::EXECUTION_KEY ? 'bounded_adapter' : 'metadata_only'])->all();
    }

    public function models(int $owner): array
    {
        $default = DB::table('ai_resource_preferences')->where('user_id', $owner)->value('default_model_id');
        $hasPool = $this->hasPoolColumns();

        return DB::table('ai_models as m')->join('ai_providers as p', 'p.id', '=', 'm.provider_id')
            ->where('m.user_id', $owner)->where('p.user_id', $owner)->orderBy('m.name')->limit(100)
            ->get(['m.*', 'p.name as provider_name', 'p.enabled as provider_enabled', 'p.registry_key', 'p.family'])
            ->map(function ($m) use ($default, $hasPool) {
                $supported = $this->supported($m);
                $surface = $hasPool ? ($m->execution_surface ?? ($m->execution_key === self::EXECUTION_KEY ? self::EXECUTION_KEY : 'catalog_only')) : ($m->execution_key === self::EXECUTION_KEY ? self::EXECUTION_KEY : 'catalog_only');
                $efforts = $hasPool && is_string($m->reasoning_efforts ?? null) ? json_decode($m->reasoning_efforts, true) : [];
                $availability = $supported
                    ? ($surface === self::EXECUTION_KEY ? 'rate_limited_last_probe' : 'available')
                    : 'not_verified';

                return (array) $m + [
                    'capability_list' => json_decode($m->capabilities, true),
                    'reasoning_effort_list' => is_array($efforts) ? $efforts : [],
                    'default_reasoning_effort' => $hasPool ? ($m->default_reasoning_effort ?? null) : null,
                    'account_id' => $hasPool ? ($m->account_id ?? null) : null,
                    'execution_surface' => $surface,
                    'favorite' => $hasPool ? (bool) ($m->favorite ?? false) : false,
                    'adapter_supported' => $supported,
                    'selectable' => $supported && (bool) $m->enabled && (bool) $m->provider_enabled,
                    'availability' => $availability,
                    'auth_status' => in_array($surface, [self::CODEX_CLI_KEY, self::ANTIGRAVITY_CLI_KEY], true) ? 'authenticated_pool' : 'not_live_verified',
                    'origin' => $m->execution_key ? 'existing_adapter' : ($surface === self::CODEX_CLI_KEY ? 'codex_catalog' : ($surface === self::ANTIGRAVITY_CLI_KEY ? 'antigravity_catalog' : 'registered')),
                    'is_default' => $default === $m->id,
                ];
            })->all();
    }

    public function accounts(int $owner): array
    {
        $hasPool = $this->hasPoolColumns();
        $columns = ['a.id', 'a.label', 'a.provider_id', 'a.auth_method', 'a.enabled', 'p.name as provider_name', 'p.family as provider_family'];
        if ($hasPool) {
            $columns = array_merge($columns, ['a.external_ref', 'a.email', 'a.plan_type', 'a.auth_status', 'a.availability', 'a.is_default', 'a.usage_snapshot', 'a.last_synced_at']);
        }

        return DB::table('ai_accounts as a')->join('ai_providers as p', 'p.id', '=', 'a.provider_id')
            ->where('a.user_id', $owner)->where('p.user_id', $owner)->orderBy('a.label')->limit(100)
            ->get($columns)
            ->map(function ($a) use ($hasPool) {
                $usage = $hasPool && is_string($a->usage_snapshot ?? null) ? json_decode($a->usage_snapshot, true) : null;

                return array_replace((array) $a, [
                    'authentication' => $hasPool ? ($a->auth_status ?? 'not_verified') : 'not_verified',
                    'connection' => $hasPool && ($a->auth_status ?? 'not_verified') !== 'not_verified' ? 'app_server_verified' : 'metadata_only',
                    'availability' => $hasPool ? ($a->availability ?? 'unavailable') : 'unavailable',
                    'is_default' => $hasPool ? (bool) ($a->is_default ?? false) : false,
                    'usage_snapshot' => is_array($usage) ? $usage : null,
                ]);
            })->all();
    }

    public function registerExisting(int $owner): void
    {
        DB::transaction(function () use ($owner) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $provider = DB::table('ai_providers')->where('user_id', $owner)->where('registry_key', self::EXECUTION_KEY)->first();
            if ($provider) {
                return;
            }
            $id = (string) Str::uuid();
            $model = (string) Str::uuid();
            DB::table('ai_providers')->insert(['id' => $id, 'user_id' => $owner, 'name' => 'OpenAI Codex', 'family' => 'openai_codex',
                'enabled' => true, 'registry_key' => self::EXECUTION_KEY, 'created_at' => now(), 'updated_at' => now()]);
            $modelRow = ['id' => $model, 'user_id' => $owner, 'provider_id' => $id, 'name' => 'Codex · gpt-6-sol',
                'model_key' => 'gpt-6-sol', 'capabilities' => '["text"]', 'context_budget' => 8000, 'enabled' => true,
                'execution_key' => self::EXECUTION_KEY, 'created_at' => now(), 'updated_at' => now()];
            if ($this->hasPoolColumns()) {
                $modelRow['execution_surface'] = self::EXECUTION_KEY;
            }
            DB::table('ai_models')->insert($modelRow);
        });
    }

    public function save(int $owner, string $kind, array $data, ?string $id = null): void
    {
        DB::transaction(function () use ($owner, $kind, $data, $id) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $table = ['providers' => 'ai_providers', 'accounts' => 'ai_accounts', 'models' => 'ai_models'][$kind];
            $existing = $id ? DB::table($table)->where('id', $id)->where('user_id', $owner)->first() : null;
            abort_if($id && ! $existing, 404);
            abort_if(DB::table($table)->where('user_id', $owner)->count() >= 100 && ! $existing, 422, 'Registry limit reached.');
            if ($kind !== 'providers') {
                $provider = DB::table('ai_providers')->where('id', $data['provider_id'])->where('user_id', $owner)->first();
                abort_unless($provider, 404);
            }
            if ($kind === 'accounts' && ! in_array($data['auth_method'], $this->catalog()[$provider->family]['auth_methods'], true)) {
                throw ValidationException::withMessages(['auth_method' => 'Authentication method does not match this provider contract.']);
            }
            if ($kind === 'models') {
                $duplicate = DB::table('ai_models')->where('provider_id', $data['provider_id'])->where('model_key', $data['model_key'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['model_key' => 'This model is already registered with the provider.']);
                }
                if ($existing?->execution_key && ($existing->model_key !== $data['model_key'] || $existing->provider_id !== $data['provider_id'])) {
                    throw ValidationException::withMessages(['model_key' => 'The bounded adapter identity is fixed. Register a separate candidate instead.']);
                }
                $data['capabilities'] = json_encode($existing?->execution_key ? ['text'] : $data['capabilities'], JSON_THROW_ON_ERROR);
                if (! $this->hasPoolColumns()) {
                    unset($data['account_id'], $data['default_reasoning_effort'], $data['reasoning_efforts'], $data['execution_surface']);
                }
            }
            if ($kind === 'providers' && $existing?->registry_key && $data['family'] !== $existing->family) {
                throw ValidationException::withMessages(['family' => 'Existing adapter family cannot be changed.']);
            }
            $data['updated_at'] = now();
            if ($existing) {
                DB::table($table)->where('id', $id)->update($data);

                return;
            }
            DB::table($table)->insert($data + ['id' => (string) Str::uuid(), 'user_id' => $owner, 'created_at' => now()]);
        });
    }

    public function setDefault(int $owner, string $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $this->selection($owner, $id);
            DB::table('ai_resource_preferences')->updateOrInsert(['user_id' => $owner], ['default_model_id' => $id]);
        });
    }

    public function toggleFavoriteModel(int $owner, string $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $model = DB::table('ai_models')->where('id', $id)->where('user_id', $owner)->first();
            abort_unless($model, 404);
            if ($this->hasPoolColumns()) {
                DB::table('ai_models')->where('id', $id)->update(['favorite' => ! ($model->favorite ?? false), 'updated_at' => now()]);
            }
        });
    }

    public function setDefaultAccount(int $owner, string $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $exists = DB::table('ai_accounts')->where('id', $id)->where('user_id', $owner)->exists();
            abort_unless($exists, 404);
            if ($this->hasPoolColumns()) {
                DB::table('ai_accounts')->where('user_id', $owner)->update(['is_default' => false]);
                DB::table('ai_accounts')->where('id', $id)->update(['is_default' => true, 'updated_at' => now()]);
            }
        });
    }

    public function delete(int $owner, string $kind, string $id): void
    {
        DB::transaction(function () use ($owner, $kind, $id) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $table = ['providers' => 'ai_providers', 'accounts' => 'ai_accounts', 'models' => 'ai_models'][$kind];
            $existing = DB::table($table)->where('id', $id)->where('user_id', $owner)->first();
            abort_unless($existing, 404);

            if ($kind === 'accounts') {
                if ($this->hasPoolColumns()) {
                    DB::table('ai_models')->where('user_id', $owner)->where('account_id', $id)->update(['account_id' => null]);
                }
                DB::table('ai_accounts')->where('id', $id)->delete();

                return;
            }

            if ($kind === 'models') {
                if (DB::table('ai_conversations')->where('model_id', $id)->exists()) {
                    throw ValidationException::withMessages(['model' => 'This model is linked to existing conversations. Disable it instead.']);
                }
                DB::table('ai_resource_preferences')->where('user_id', $owner)->where('default_model_id', $id)->update(['default_model_id' => null]);
                DB::table('ai_models')->where('id', $id)->delete();

                return;
            }

            if (DB::table('ai_models')->where('provider_id', $id)->exists() || DB::table('ai_accounts')->where('provider_id', $id)->exists()) {
                throw ValidationException::withMessages(['provider' => 'Remove associated models and account profiles before removing this provider.']);
            }
            DB::table('ai_providers')->where('id', $id)->delete();
        });
    }

    /** @param array{providers?: list<array<string, mixed>>, accounts?: list<array<string, mixed>>, models?: list<array<string, mixed>>} $discovered */
    public function syncDiscovered(int $owner, array $discovered): void
    {
        DB::transaction(function () use ($owner, $discovered) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $catalog = $this->catalog();
            $hasPool = $this->hasPoolColumns();
            $providersByFamily = [];
            $defaultAccountId = null;

            foreach ($discovered['providers'] ?? [] as $item) {
                $family = $item['family'] ?? '';
                if (! array_key_exists($family, $catalog)) {
                    continue;
                }
                if ($family === 'openai_codex') {
                    $this->registerExisting($owner);
                    $existing = DB::table('ai_providers')->where('user_id', $owner)->where('registry_key', self::EXECUTION_KEY)->first();
                    if ($existing) {
                        $providersByFamily[$family] = $existing->id;
                    }

                    continue;
                }
                $existing = DB::table('ai_providers')->where('user_id', $owner)->where('family', $family)->first();
                if ($existing) {
                    $providersByFamily[$family] = $existing->id;

                    continue;
                }
                if (DB::table('ai_providers')->where('user_id', $owner)->count() >= 100) {
                    continue;
                }
                $pid = (string) Str::uuid();
                DB::table('ai_providers')->insert([
                    'id' => $pid,
                    'user_id' => $owner,
                    'name' => mb_substr((string) ($item['name'] ?? $catalog[$family]['label']), 0, 100),
                    'family' => $family,
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $providersByFamily[$family] = $pid;
            }

            foreach ($discovered['accounts'] ?? [] as $acc) {
                $family = $acc['provider_family'] ?? '';
                $providerId = $providersByFamily[$family]
                    ?? DB::table('ai_providers')->where('user_id', $owner)->where('family', $family)->value('id');
                if (! $providerId) {
                    continue;
                }
                $label = mb_substr((string) ($acc['label'] ?? 'Local profile'), 0, 100);
                $method = $acc['auth_method'] ?? 'not_verified';
                if (! in_array($method, $catalog[$family]['auth_methods'] ?? ['not_verified'], true)) {
                    $method = $catalog[$family]['auth_methods'][0] ?? 'not_verified';
                }

                $externalRef = isset($acc['external_ref']) ? mb_substr((string) $acc['external_ref'], 0, 80) : null;
                $existing = null;
                if ($hasPool && $externalRef) {
                    $existing = DB::table('ai_accounts')->where('user_id', $owner)->where('external_ref', $externalRef)->first();
                }
                if (! $existing) {
                    $existing = DB::table('ai_accounts')->where('user_id', $owner)->where('provider_id', $providerId)->where('label', $label)->first();
                }

                $poolCols = $hasPool ? [
                    'external_ref' => $externalRef,
                    'email' => isset($acc['email']) ? mb_substr((string) $acc['email'], 0, 160) : null,
                    'plan_type' => isset($acc['plan_type']) ? mb_substr((string) $acc['plan_type'], 0, 40) : null,
                    'auth_status' => mb_substr((string) ($acc['auth_status'] ?? 'not_verified'), 0, 40),
                    'availability' => mb_substr((string) ($acc['availability'] ?? 'unavailable'), 0, 40),
                    'is_default' => (bool) ($acc['is_default'] ?? false),
                    'usage_snapshot' => isset($acc['usage_snapshot']) && is_array($acc['usage_snapshot']) ? json_encode($acc['usage_snapshot'], JSON_THROW_ON_ERROR) : null,
                    'last_synced_at' => now(),
                ] : [];

                if ($existing) {
                    DB::table('ai_accounts')->where('id', $existing->id)->update(['label' => $label, 'updated_at' => now()] + $poolCols);
                    if ($family === 'openai_codex' && ($acc['is_default'] ?? false)) {
                        $defaultAccountId = $existing->id;
                    }

                    continue;
                }

                if (DB::table('ai_accounts')->where('user_id', $owner)->count() < 100) {
                    $aid = (string) Str::uuid();
                    DB::table('ai_accounts')->insert([
                        'id' => $aid,
                        'user_id' => $owner,
                        'provider_id' => $providerId,
                        'label' => $label,
                        'auth_method' => $method,
                        'enabled' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + $poolCols);
                    if ($family === 'openai_codex' && ($acc['is_default'] ?? false)) {
                        $defaultAccountId = $aid;
                    }
                }
            }

            foreach ($discovered['models'] ?? [] as $m) {
                $family = $m['provider_family'] ?? '';
                $providerId = $providersByFamily[$family]
                    ?? DB::table('ai_providers')->where('user_id', $owner)->where('family', $family)->value('id');
                $modelKey = (string) ($m['model_key'] ?? '');
                if (! $providerId || $modelKey === '') {
                    continue;
                }
                $existing = DB::table('ai_models')->where('provider_id', $providerId)->where('model_key', $modelKey)->first();
                $requestedSurface = (string) ($m['execution_surface'] ?? '');
                $surface = 'catalog_only';
                if ($family === 'openai_codex' && $requestedSurface === self::CODEX_CLI_KEY) {
                    $surface = self::CODEX_CLI_KEY;
                } elseif ($family === 'google_antigravity' && $requestedSurface === self::ANTIGRAVITY_CLI_KEY) {
                    $surface = self::ANTIGRAVITY_CLI_KEY;
                }
                $poolCols = $hasPool ? [
                    'account_id' => $family === 'openai_codex' ? $defaultAccountId : null,
                    'reasoning_efforts' => isset($m['reasoning_efforts']) && is_array($m['reasoning_efforts']) ? json_encode(array_values($m['reasoning_efforts']), JSON_THROW_ON_ERROR) : null,
                    'default_reasoning_effort' => isset($m['default_reasoning_effort']) ? mb_substr((string) $m['default_reasoning_effort'], 0, 24) : null,
                    'last_synced_at' => now(),
                ] : [];

                if ($existing) {
                    if ($hasPool && ! $existing->execution_key) {
                        DB::table('ai_models')->where('id', $existing->id)->update(['execution_surface' => $surface, 'updated_at' => now()] + $poolCols);
                    } elseif ($hasPool && $existing->execution_key) {
                        DB::table('ai_models')->where('id', $existing->id)->update($poolCols + ['updated_at' => now()]);
                    }

                    continue;
                }
                if (DB::table('ai_models')->where('user_id', $owner)->count() >= 100) {
                    continue;
                }
                $row = [
                    'id' => (string) Str::uuid(),
                    'user_id' => $owner,
                    'provider_id' => $providerId,
                    'name' => mb_substr((string) ($m['name'] ?? $modelKey), 0, 100),
                    'model_key' => mb_substr($modelKey, 0, 120),
                    'capabilities' => json_encode($surface === self::CODEX_CLI_KEY ? ['text', 'code'] : ['text'], JSON_THROW_ON_ERROR),
                    'context_budget' => 8000,
                    'enabled' => true,
                    'execution_key' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($hasPool) {
                    $row['execution_surface'] = $surface;
                    $row += $poolCols;
                }
                DB::table('ai_models')->insert($row);
            }
        });
    }

    public function selection(int $owner, ?string $id): ?array
    {
        $models = $this->models($owner);
        if ($id === null) {
            $id = DB::table('ai_resource_preferences')->where('user_id', $owner)->value('default_model_id');
            if ($id === null) {
                $id = collect($models)->firstWhere('execution_key', self::EXECUTION_KEY)['id'] ?? null;
            }
        }
        if ($id === null) {
            return null;
        }
        $model = collect($models)->firstWhere('id', $id);
        if (! $model || ! $model['selectable']) {
            throw ValidationException::withMessages(['model_id' => 'This model is disabled or has no verified connector adapter.']);
        }

        return $model;
    }

    public function guardClaim(int $owner, object $task): void
    {
        $settings = json_decode($task->execution_settings ?? '{}', true) ?? [];
        $model = $this->selection($owner, $settings['model_id'] ?? null);
        if (! $model) {
            return;
        }
        $expectedProvider = $model['family'] === 'openai_codex' ? 'openai-codex' : $model['family'];
        abort_unless(($settings['provider'] ?? 'openai-codex') === $expectedProvider && ($settings['model'] ?? 'gpt-6-sol') === $model['model_key'], 409, 'Execution adapter mismatch.');
    }

    private function supported(object $model): bool
    {
        if ($model->execution_key === self::EXECUTION_KEY && $model->registry_key === self::EXECUTION_KEY && $model->family === 'openai_codex' && $model->model_key === 'gpt-6-sol') {
            return true;
        }

        if (! $this->hasPoolColumns()) {
            return false;
        }

        if (($model->execution_surface ?? null) === self::CODEX_CLI_KEY && $model->family === 'openai_codex') {
            return true;
        }

        return ($model->execution_surface ?? null) === self::ANTIGRAVITY_CLI_KEY && $model->family === 'google_antigravity';
    }
}
