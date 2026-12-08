<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use App\Services\PersonalAi\Resources;
use App\Services\PersonalAi\Router;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RouterAndComboTest extends TestCase
{
    use RefreshDatabase;

    public function test_combos_crud_duplication_and_owner_isolation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner->fresh())->post('/combos', [
            'name' => 'Engineering Fast',
            'template_key' => 'software_engineering',
            'strategy' => 'capability',
            'reasoning_mode' => 'auto',
            'required_capabilities' => ['text', 'code'],
            'cost_policy' => 'zero_paid_fallback',
            'enabled' => true,
        ])->assertRedirect();

        $comboId = DB::table('ai_combos')->where('user_id', $owner->id)->value('id');
        $this->assertNotNull($comboId);

        $this->actingAs($owner->fresh())->post('/combos/'.$comboId.'/duplicate')->assertRedirect();
        $this->assertDatabaseCount('ai_combos', 2);

        $this->actingAs($other->fresh())->patch('/combos/'.$comboId, [
            'name' => 'Hijacked',
            'strategy' => 'explicit',
            'reasoning_mode' => 'auto',
        ])->assertNotFound();

        $this->actingAs($owner->fresh())->get('/combos')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('combos/index')
            ->has('combos', 2)
            ->has('templates', 8));
    }

    public function test_deterministic_router_combo_reasoning_and_antigravity_failover_checkpoint(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner->fresh())->post('/resources/discover', [
            'providers' => [
                ['name' => 'OpenAI Codex', 'family' => 'openai_codex'],
                ['name' => 'Google Antigravity', 'family' => 'google_antigravity'],
            ],
            'accounts' => [
                [
                    'label' => 'active@example.com',
                    'provider_family' => 'openai_codex',
                    'auth_method' => 'local_oauth',
                    'external_ref' => 'codex-active',
                    'email' => 'active@example.com',
                    'plan_type' => 'team',
                    'auth_status' => 'authenticated',
                    'availability' => 'available',
                    'is_default' => true,
                    'usage_snapshot' => [
                        'status' => 'ok',
                        'primary' => ['used_percent' => 92, 'remaining_percent' => 8, 'window_mins' => 300],
                    ],
                ],
                [
                    'label' => 'Antigravity CLI (1.5.0)',
                    'provider_family' => 'google_antigravity',
                    'auth_method' => 'local_oauth',
                    'auth_status' => 'authenticated',
                    'availability' => 'available',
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
                [
                    'name' => 'Gemini 4 Hydrogen (Medium)',
                    'provider_family' => 'google_antigravity',
                    'model_key' => 'gemini-4-hydrogen-medium',
                    'execution_surface' => 'antigravity_cli',
                    'reasoning_efforts' => ['medium'],
                    'default_reasoning_effort' => 'medium',
                ],
            ],
        ])->assertRedirect();

        $resources = new Resources;
        $codexModel = collect($resources->models($owner->id))->firstWhere('model_key', 'gpt-6.1-sol');
        $agyModel = collect($resources->models($owner->id))->firstWhere('model_key', 'gemini-4-hydrogen-medium');
        $this->assertTrue($agyModel['selectable']);

        // Deterministic local-only routing never calls AI.
        $router = new Router;
        $local = $router->decide($owner->id, ['deterministic_only' => true]);
        $this->assertFalse($local['requires_ai']);
        $this->assertSame('deterministic_local', $local['selected_agent']);

        // Create combo prioritizing Codex first, Antigravity fallback.
        $this->actingAs($owner->fresh())->post('/combos', [
            'name' => 'Auto Resilience',
            'strategy' => 'ordered_priority',
            'primary_model_id' => $codexModel['id'],
            'fallback_model_ids' => [$agyModel['id']],
            'reasoning_mode' => 'auto',
            'cost_policy' => 'zero_paid_fallback',
            'enabled' => true,
        ])->assertRedirect();
        $comboId = DB::table('ai_combos')->where('user_id', $owner->id)->value('id');

        // Start chat using the combo: tight Codex quota (8% remaining) auto-downshifts reasoning to 'low'.
        $chatKey = (string) Str::uuid();
        $this->actingAs($owner->fresh())->post('/chat/start', [
            'key' => $chatKey,
            'content' => 'Refactor the authentication guard',
            'combo_id' => $comboId,
        ])->assertRedirect('/chat/'.$chatKey);

        $task = DB::table('ai_tasks')->first();
        $settings = json_decode($task->execution_settings, true);
        $this->assertSame('gpt-6.1-sol', $settings['model']);
        $this->assertSame('codex_cli', $settings['agent']);
        $this->assertSame('low', $settings['reasoning_effort']);

        // Pending/unknown tasks MUST NOT failover (409 Conflict).
        $this->actingAs($owner->fresh())->post('/tasks/'.$task->id.'/failover')->assertConflict();

        // Simulate settled terminal rate-limit failure on Codex task.
        $foundation = new Foundation;
        $device = $foundation->registerDevice($owner->id, 'Linux');
        $claim = $foundation->claim($device['token'], (string) Str::uuid(), $task->id);
        $foundation->deliver($device['token'], $task->id, $claim['attempt_id'], 'completion', (string) Str::uuid(), '429 rate limited', 'failed');

        // Controlled failover creates handover checkpoint and queues unfinished work on Antigravity.
        $this->actingAs($owner->fresh())->post('/tasks/'.$task->id.'/failover')->assertRedirect();
        $handoverTask = DB::table('ai_tasks')->where('id', '!=', $task->id)->first();
        $this->assertNotNull($handoverTask);
        $handoverSettings = json_decode($handoverTask->execution_settings, true);
        $this->assertSame('antigravity_cli', $handoverSettings['agent']);
        $this->assertSame('gemini-4-hydrogen-medium', $handoverSettings['model']);
        $this->assertStringContainsString('[CHECKPOINT HANDOVER FROM '.$task->id.']', $handoverTask->objective);
        $this->assertDatabaseHas('ai_routing_decisions', ['fallback_from_task_id' => $task->id, 'selected_agent' => 'antigravity_cli']);

        // Usage page displays observed routing decisions and totals cleanly.
        $this->actingAs($owner->fresh())->get('/usage')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('usage/index')
            ->where('summary.tasks_count', 2)
            ->has('decisions', 2));
    }
}
