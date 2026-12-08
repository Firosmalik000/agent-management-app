<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use App\Services\PersonalAi\Resources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ResourceRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_registry_owner_scoping_and_no_credential_fields(): void
    {
        $owner = User::factory()->create();
        $this->get('/resources/providers')->assertRedirect('/login');
        $this->actingAs($owner->fresh())->post('/resources/providers', ['name' => 'Local candidate', 'family' => 'local', 'enabled' => true])->assertRedirect();
        $provider = DB::table('ai_providers')->first();
        $this->get('/resources/providers')->assertOk()->assertInertia(fn (Assert $p) => $p->component('resources/index')->where('providers.0.support', 'metadata_only')->where('providers.0.connection', 'not_verified'));
        $this->post('/resources/providers', ['name' => 'Secret rejected', 'family' => 'custom', 'enabled' => true, 'api_key' => 'DO_NOT_STORE'])->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input.api_key');
        $this->actingAs(User::factory()->create()->fresh())->patch('/resources/providers/'.$provider->id, ['name' => 'Stolen', 'family' => 'local', 'enabled' => true])->assertNotFound();
    }

    public function test_existing_adapter_registration_is_idempotent_not_authentication(): void
    {
        $owner = User::factory()->create();
        $r = new Resources;
        $r->registerExisting($owner->id);
        $r->registerExisting($owner->id);
        $this->assertDatabaseCount('ai_providers', 1);
        $this->assertDatabaseCount('ai_models', 1);
        $this->assertDatabaseCount('ai_accounts', 0);
        $model = $r->models($owner->id)[0];
        $this->assertTrue($model['adapter_supported']);
        $this->assertSame('rate_limited_last_probe', $model['availability']);
        $this->assertSame('not_live_verified', $model['auth_status']);
    }

    public function test_account_metadata_never_establishes_authentication_or_accepts_tokens(): void
    {
        $owner = User::factory()->create();
        $r = new Resources;
        $r->registerExisting($owner->id);
        $provider = $r->providers($owner->id)[0];
        $this->actingAs($owner->fresh())->post('/resources/accounts', ['label' => 'Personal profile', 'provider_id' => $provider['id'], 'auth_method' => 'local_oauth', 'enabled' => true])->assertRedirect();
        $this->get('/resources/accounts')->assertInertia(fn (Assert $p) => $p->where('accounts.0.authentication', 'not_verified')->where('accounts.0.connection', 'metadata_only'));
        $this->post('/resources/accounts', ['label' => 'Secret', 'provider_id' => $provider['id'], 'auth_method' => 'local_oauth', 'enabled' => true, 'refresh_token' => 'REJECT'])->assertSessionHasErrors('refresh_token')->assertSessionMissing('_old_input.refresh_token');
        $this->assertDatabaseCount('ai_accounts', 1);
    }

    public function test_model_candidates_cannot_become_executable_or_default_and_edits_are_bounded(): void
    {
        $owner = User::factory()->create();
        $r = new Resources;
        $r->registerExisting($owner->id);
        $known = $r->models($owner->id)[0];
        $data = ['name' => 'Registered candidate', 'provider_id' => $known['provider_id'], 'model_key' => 'candidate', 'capabilities' => ['text', 'vision'], 'context_budget' => 8000, 'enabled' => true];
        $this->actingAs($owner->fresh())->post('/resources/models', $data)->assertRedirect();
        $candidate = collect($r->models($owner->id))->firstWhere('model_key', 'candidate');
        $this->assertFalse($candidate['selectable']);
        $this->assertSame('not_verified', $candidate['availability']);
        $this->post('/resources/models/'.$candidate['id'].'/default')->assertSessionHasErrors('model_id');
        $this->post('/resources/models/'.$known['id'].'/default')->assertRedirect();
        $this->assertTrue(collect($r->models($owner->id))->firstWhere('id', $known['id'])['is_default']);
        $edit = ['name' => 'My Codex', 'provider_id' => $known['provider_id'], 'model_key' => $known['model_key'], 'capabilities' => ['vision', 'tools'], 'context_budget' => 1024, 'enabled' => false];
        $this->patch('/resources/models/'.$known['id'], $edit)->assertRedirect();
        $updated = collect($r->models($owner->id))->firstWhere('id', $known['id']);
        $this->assertFalse($updated['selectable']);
        $this->assertSame(['text'], $updated['capability_list']);
        $this->assertSame(1024, $updated['context_budget']);
        $this->post('/resources/models', $data + ['execution_key' => 'hermes_codex_text'])->assertSessionHasErrors('execution_key');
        $this->patch('/resources/models/'.$known['id'], array_replace($edit, ['context_budget' => 8001]))->assertSessionHasErrors('context_budget');
        $this->actingAs(User::factory()->create()->fresh())->post('/resources/models/'.$known['id'].'/default')->assertSessionHasErrors('model_id');
    }

    public function test_chat_selection_context_snapshot_and_disabled_claim_are_fail_closed_without_provider(): void
    {
        $owner = User::factory()->create();
        $r = new Resources;
        $r->registerExisting($owner->id);
        $model = $r->models($owner->id)[0];
        $r->setDefault($owner->id, $model['id']);
        DB::table('ai_models')->where('id', $model['id'])->update(['context_budget' => 512]);
        $key = (string) Str::uuid();
        $this->actingAs($owner->fresh())->post('/chat/start', ['key' => $key, 'content' => 'Bounded local test', 'model_id' => $model['id']])->assertRedirect('/chat/'.$key);
        $this->assertDatabaseHas('ai_conversations', ['id' => $key, 'model_id' => $model['id']]);
        $task = DB::table('ai_tasks')->first();
        $snapshot = json_decode($task->execution_settings, true);
        $this->assertSame($model['id'], $snapshot['model_id']);
        $this->assertSame(512, $snapshot['context_budget']);
        $this->assertFalse($snapshot['paid_fallback']);
        $this->assertSame([], $snapshot['tools']);
        $this->get('/chat/'.$key)->assertInertia(fn (Assert $p) => $p->where('registeredModels.0.id', $model['id'])->where('conversation.model_id', $model['id']));
        $second = (string) Str::uuid();
        $this->post('/chat/start', ['key' => $second, 'content' => str_repeat('a', 600), 'model_id' => $model['id']])->assertSessionHasErrors('content');
        $this->assertDatabaseCount('ai_tasks', 1);
        $this->assertDatabaseCount('ai_conversations', 1);
        $f = new Foundation;
        $device = $f->registerDevice($owner->id, 'Deterministic device');
        DB::table('ai_models')->where('id', $model['id'])->update(['enabled' => false]);
        try {
            $f->claim($device['token'], (string) Str::uuid(), $task->id);
            $this->fail('Disabled model was claimed');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('model_id', $e->errors());
        }
        $this->assertDatabaseHas('ai_tasks', ['id' => $task->id, 'status' => 'pending', 'attempt_id' => null]);
        DB::table('ai_models')->where('id', $model['id'])->update(['enabled' => true]);
        $claimKey = (string) Str::uuid();
        $claim = $f->claim($device['token'], $claimKey, $task->id);
        DB::table('ai_models')->where('id', $model['id'])->update(['enabled' => false]);
        $this->assertSame($claim['attempt_id'], $f->claim($device['token'], $claimKey, $task->id)['attempt_id']);
    }

    public function test_conversation_model_preference_is_owner_scoped_and_never_rewrites_queued_settings(): void
    {
        $owner = User::factory()->create();
        $resources = new Resources;
        $resources->registerExisting($owner->id);
        $model = $resources->models($owner->id)[0];
        $foreign = User::factory()->create();
        $resources->registerExisting($foreign->id);
        $foreignModel = $resources->models($foreign->id)[0];
        $key = (string) Str::uuid();
        $this->actingAs($owner->fresh())->post('/chat', ['key' => $key, 'title' => 'Preference test'])->assertRedirect();
        $this->patch('/chat/'.$key, ['model_id' => $foreignModel['id']])->assertSessionHasErrors('model_id');
        $this->patch('/chat/'.$key, ['model_id' => $model['id']])->assertRedirect();
        $this->post('/chat/'.$key.'/messages', ['key' => (string) Str::uuid(), 'content' => 'Deterministic queued fixture'])->assertRedirect();
        $snapshot = DB::table('ai_tasks')->value('execution_settings');
        DB::table('ai_providers')->where('id', $model['provider_id'])->update(['enabled' => false]);
        $second = (string) Str::uuid();
        $this->post('/chat/start', ['key' => $second, 'content' => 'Must not queue'])->assertSessionHasErrors('model_id');
        $this->assertSame($snapshot, DB::table('ai_tasks')->value('execution_settings'));
        $this->assertDatabaseCount('ai_tasks', 1);
        $this->assertDatabaseHas('ai_tasks', ['status' => 'pending', 'attempt_id' => null]);
    }

    public function test_resource_discovery_and_owner_scoped_removal(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        // Rejects credential-like payloads on discovery.
        $this->actingAs($owner->fresh())->post('/resources/discover', [
            'token' => 'FORBIDDEN',
        ])->assertSessionHasErrors('token');

        $this->actingAs($owner->fresh())->post('/resources/discover', [
            'providers' => [
                ['name' => 'OpenAI Codex', 'family' => 'openai_codex'],
                ['name' => 'Google Antigravity', 'family' => 'google_antigravity'],
                ['name' => 'Local Ollama', 'family' => 'local'],
            ],
            'accounts' => [
                ['label' => 'Codex local session', 'provider_family' => 'openai_codex', 'auth_method' => 'local_oauth'],
                ['label' => 'Antigravity local profile', 'provider_family' => 'google_antigravity', 'auth_method' => 'not_verified'],
            ],
            'models' => [
                ['name' => 'Ollama · qwen2.5-coder:7b', 'provider_family' => 'local', 'model_key' => 'qwen2.5-coder:7b'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseCount('ai_providers', 3);
        $this->assertDatabaseCount('ai_accounts', 2);
        $this->assertDatabaseCount('ai_models', 2);

        $ollama = collect((new Resources)->models($owner->id))->firstWhere('model_key', 'qwen2.5-coder:7b');
        $this->assertFalse($ollama['adapter_supported']);
        $this->assertFalse($ollama['selectable']);

        $account = (new Resources)->accounts($owner->id)[0];
        $this->actingAs($other->fresh())->delete('/resources/accounts/'.$account['id'])->assertNotFound();
        $this->actingAs($owner->fresh())->delete('/resources/accounts/'.$account['id'])->assertRedirect();
        $this->assertDatabaseMissing('ai_accounts', ['id' => $account['id']]);

        $this->actingAs($owner->fresh())->delete('/resources/models/'.$ollama['id'])->assertRedirect();
        $this->assertDatabaseMissing('ai_models', ['id' => $ollama['id']]);
    }

    public function test_codex_pool_sync_and_model_selection_map_to_execution_request(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner->fresh())->post('/resources/discover', [
            'providers' => [
                ['name' => 'OpenAI Codex', 'family' => 'openai_codex'],
            ],
            'accounts' => [
                [
                    'label' => 'team@example.com',
                    'provider_family' => 'openai_codex',
                    'auth_method' => 'local_oauth',
                    'external_ref' => 'codex-active',
                    'email' => 'team@example.com',
                    'plan_type' => 'team',
                    'auth_status' => 'authenticated',
                    'availability' => 'available',
                    'is_default' => true,
                    'usage_snapshot' => [
                        'status' => 'ok',
                        'primary' => ['used_percent' => 85, 'remaining_percent' => 15, 'window_mins' => 300],
                    ],
                ],
            ],
            'models' => [
                [
                    'name' => 'GPT-6.1-Sol',
                    'provider_family' => 'openai_codex',
                    'model_key' => 'gpt-6.1-sol',
                    'execution_surface' => 'codex_exec_cli',
                    'reasoning_efforts' => ['low', 'medium', 'high'],
                    'default_reasoning_effort' => 'medium',
                ],
            ],
        ])->assertRedirect();

        $resources = new Resources;
        $account = $resources->accounts($owner->id)[0];
        $this->assertSame('team@example.com', $account['email']);
        $this->assertSame('authenticated', $account['authentication']);
        $this->assertTrue($account['is_default']);
        $this->assertSame(15, $account['usage_snapshot']['primary']['remaining_percent']);

        $codexModel = collect($resources->models($owner->id))->firstWhere('model_key', 'gpt-6.1-sol');
        $this->assertTrue($codexModel['selectable']);
        $this->assertSame('codex_exec_cli', $codexModel['execution_surface']);
        $this->assertSame(['low', 'medium', 'high'], $codexModel['reasoning_effort_list']);

        $chatKey = (string) Str::uuid();
        $this->actingAs($owner->fresh())->post('/chat/start', [
            'key' => $chatKey,
            'content' => 'Inspect repository safely',
            'model_id' => $codexModel['id'],
            'reasoning_effort' => 'medium',
        ])->assertRedirect('/chat/'.$chatKey);

        $task = DB::table('ai_tasks')->first();
        $settings = json_decode($task->execution_settings, true);
        $this->assertSame('gpt-6.1-sol', $settings['model']);
        $this->assertSame('codex_cli', $settings['agent']);
        $this->assertSame('medium', $settings['reasoning_effort']);
        $this->assertSame($account['id'], $settings['account_id']);

        $device = (new Foundation)->registerDevice($owner->id, 'Linux');
        $claim = (new Foundation)->claim($device['token'], (string) Str::uuid(), $task->id);
        $this->assertSame($task->id, $claim['task_id']);
    }
}
