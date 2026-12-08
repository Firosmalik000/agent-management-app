<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Conversations;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CollaborativeIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_memory_skills_and_selective_chat_enrichment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner->fresh())
            ->post('/memories', [
                'scope' => 'global',
                'kind' => 'preference',
                'title' => 'Frontend token discipline',
                'content' => 'Always reuse shadcn base-nova tokens and keep nesting flat.',
                'tags' => ['frontend', 'shadcn'],
                'pinned' => true,
            ])
            ->assertRedirect();

        $memory = DB::table('ai_memories')->where('user_id', $owner->id)->first();
        $this->assertNotNull($memory);
        $this->assertTrue((bool) $memory->pinned);

        $this->actingAs($other->fresh())
            ->post('/memories/'.$memory->id.'/pin')
            ->assertNotFound();

        $this->actingAs($owner->fresh())
            ->post('/skills/sync', [
                'skills' => [
                    [
                        'slug' => 'laravel-suite',
                        'name' => 'Laravel Suite',
                        'description' => 'Laravel controllers, migrations, and Inertia React pages.',
                        'source_ecosystem' => 'codex',
                        'category' => 'engineering',
                        'instructions_excerpt' => 'Keep controllers thin and delegate to domain services.',
                        'trigger_keywords' => ['laravel', 'controller', 'migration'],
                    ],
                ],
            ])
            ->assertRedirect();

        $skill = DB::table('ai_skills')->where('user_id', $owner->id)->first();
        $this->assertNotNull($skill);

        $conversations = new Conversations;
        $convId = $conversations->create($owner->id, (string) Str::uuid(), 'Skill Chat');
        $taskId = $conversations->send($owner->id, $convId, (string) Str::uuid(), 'Create a Laravel migration and React page', new Foundation);
        $task = DB::table('ai_tasks')->where('id', $taskId)->first();
        $settings = json_decode($task->execution_settings, true);

        $this->assertContains('laravel-suite', $settings['skills']);
        $this->assertContains($memory->id, $settings['memory_ids']);
        $this->assertFalse($settings['paid_fallback']);
        $this->assertStringContainsString('Frontend token discipline', $task->objective);
    }

    public function test_collaborative_workflow_dag_workspace_lock_artifacts_and_evaluation(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $projectId = (string) Str::uuid();
        DB::table('ai_projects')->insert([
            'id' => $projectId,
            'user_id' => $owner->id,
            'name' => 'Demo App',
            'instructions' => 'Use Laravel Pint and strict tests.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner->fresh())
            ->post('/workflows', [
                'objective' => 'Research design options, prepare campaign image assets, and build React Laravel page',
                'project_id' => $projectId,
            ])
            ->assertRedirect();

        $workflow = DB::table('ai_workflows')->where('user_id', $owner->id)->first();
        $this->assertNotNull($workflow);
        $steps = DB::table('ai_workflow_steps')->where('workflow_id', $workflow->id)->orderBy('position')->get()->keyBy('step_key');
        $this->assertTrue($steps->has('understand-and-brief'));
        $this->assertTrue($steps->has('workspace-implementation'));
        $this->assertTrue($steps->has('quality-gate-delivery'));

        $briefStep = $steps->get('understand-and-brief');
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$briefStep->id.'/transition', ['action' => 'start'])
            ->assertRedirect();

        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$briefStep->id.'/transition', [
                'action' => 'complete',
                'result_summary' => 'Execution brief finalized.',
                'artifact_name' => 'execution-brief.md',
                'artifact_type' => 'markdown',
                'artifact_content' => "# Execution Brief\n- Keep single writer lock active.",
                'quality_score' => 95,
            ])
            ->assertRedirect();

        $artifact = DB::table('ai_files')->where('workflow_id', $workflow->id)->first();
        $this->assertNotNull($artifact);
        $this->get('/files/'.$artifact->id.'/preview')->assertOk();

        $researchStep = $steps->get('research-synthesis');
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$researchStep->id.'/transition', ['action' => 'complete', 'result_summary' => 'Research done'])
            ->assertRedirect();

        $implStep = $steps->get('workspace-implementation');
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$implStep->id.'/transition', ['action' => 'approve'])
            ->assertRedirect();

        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$implStep->id.'/transition', ['action' => 'start'])
            ->assertRedirect();

        // Single-writer lock must block a second concurrent workspace-write step on the same project.
        $secondWorkflowId = (string) Str::uuid();
        $secondStepId = (string) Str::uuid();
        DB::table('ai_workflows')->insert([
            'id' => $secondWorkflowId,
            'user_id' => $owner->id,
            'project_id' => $projectId,
            'title' => 'Concurrent writer',
            'objective' => 'Edit same workspace simultaneously',
            'status' => 'running',
            'workspace_lock_key' => 'project:'.$projectId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ai_workflow_steps')->insert([
            'id' => $secondStepId,
            'workflow_id' => $secondWorkflowId,
            'position' => 0,
            'step_key' => 'concurrent-write',
            'title' => 'Concurrent Write',
            'capability' => 'native_coding_agent',
            'adapter_key' => 'codex_exec_cli',
            'requires_workspace_write' => true,
            'requires_approval' => false,
            'status' => 'ready',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$secondWorkflowId.'/steps/'.$secondStepId.'/transition', ['action' => 'start'])
            ->assertStatus(409);

        // Complete workspace write, finish creative + quality gate.
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$implStep->id.'/transition', ['action' => 'complete', 'result_summary' => 'Code updated'])
            ->assertRedirect();

        $creativeStep = $steps->get('creative-asset-prep');
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$creativeStep->id.'/transition', ['action' => 'skip'])
            ->assertRedirect();

        $gateStep = $steps->get('quality-gate-delivery');
        $this->actingAs($owner->fresh())
            ->post('/workflows/'.$workflow->id.'/steps/'.$gateStep->id.'/transition', ['action' => 'complete', 'result_summary' => 'All verified', 'quality_score' => 98])
            ->assertRedirect();

        $this->assertSame('succeeded', DB::table('ai_workflows')->where('id', $workflow->id)->value('status'));
        $this->assertGreaterThanOrEqual(2, DB::table('ai_skill_evaluations')->where('user_id', $owner->id)->count());

        $this->actingAs($owner->fresh())
            ->get('/workflows')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workflows/index')
                ->where('migrationPending', false)
                ->has('projects', 1)
                ->has('projects.0.id')
                ->has('workflows', 2)
                ->has('adapters', 6));

        $this->actingAs($owner->fresh())
            ->get('/intelligence')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('intelligence/index')
                ->has('projects', 1)
                ->has('projects.0.id')
                ->where('migrationPending', false));
    }

    public function test_deterministic_vertical_slice_continuous_improvement_and_pairing_props(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();

        $this->actingAs($owner->fresh())
            ->post('/workflows/vertical-slice', [
                'objective' => 'Generate local release checklist and validate output deliverable',
                'deliver_to_chat' => true,
            ])
            ->assertRedirect();

        $slice = DB::table('ai_workflows')->where('user_id', $owner->id)->first();
        $this->assertNotNull($slice);
        $this->assertSame('succeeded', $slice->status);
        $this->assertSame('deterministic_local', $slice->mode);
        $this->assertNotNull($slice->conversation_id);
        $this->assertStringContainsString('Workflow Complete:', (string) $slice->assembled_result);

        $sliceArtifacts = DB::table('ai_files')->where('workflow_id', $slice->id)->get();
        $this->assertCount(2, $sliceArtifacts);
        $this->assertSame(1, DB::table('ai_messages')->where('conversation_id', $slice->conversation_id)->where('role', 'assistant')->count());

        // Verify continuous improvement proposal from real failed skill evidence requires explicit approval.
        $this->actingAs($owner->fresh())
            ->post('/skills/sync', [
                'skills' => [[
                    'slug' => 'experimental-skill',
                    'name' => 'Experimental Skill',
                    'source_ecosystem' => 'local',
                ]],
            ])
            ->assertRedirect();
        $skill = DB::table('ai_skills')->where('user_id', $owner->id)->where('slug', 'experimental-skill')->first();
        $this->actingAs($owner->fresh())
            ->post('/skills/evaluate', [
                'skill_id' => $skill->id,
                'outcome' => 'failed',
                'quality_score' => 30,
                'notes' => 'Validation check failed',
            ])
            ->assertRedirect();

        $this->actingAs($owner->fresh())->post('/improvements/propose')->assertRedirect();
        $proposal = DB::table('ai_improvement_proposals')->where('user_id', $owner->id)->first();
        $this->assertNotNull($proposal);
        $this->assertSame('pending_approval', $proposal->status);
        $this->assertTrue((bool) DB::table('ai_skills')->where('id', $skill->id)->value('enabled'));

        $this->actingAs($owner->fresh())
            ->post('/improvements/'.$proposal->id.'/decide', ['decision' => 'approve'])
            ->assertRedirect();
        $this->assertSame('applied', DB::table('ai_improvement_proposals')->where('id', $proposal->id)->value('status'));
        $this->assertFalse((bool) DB::table('ai_skills')->where('id', $skill->id)->value('enabled'));

        // Verify /devices and /devices/connect password-confirm props work cleanly.
        $this->actingAs($owner->fresh())
            ->get('/devices')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('devices/index')
                ->where('passwordConfirmed', false)
                ->where('openConnect', false));

        $this->actingAs($owner->fresh())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/devices/connect')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('devices/index')
                ->where('passwordConfirmed', true)
                ->where('openConnect', true));
    }
}
