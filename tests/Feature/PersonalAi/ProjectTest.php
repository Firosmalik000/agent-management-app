<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Conversations;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_context_and_owner_boundary(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner->fresh())->post('/projects', ['name' => 'Research', 'instructions' => 'Use concise Indonesian'])->assertRedirect();
        $project = DB::table('ai_projects')->first();
        $c = new Conversations;
        $id = $c->create($owner->id, (string) Str::uuid(), 'Context', $project->id);
        $task = $c->send($owner->id, $id, (string) Str::uuid(), 'Hello', new Foundation);
        $this->assertStringContainsString('Use concise Indonesian', DB::table('ai_tasks')->where('id', $task)->value('objective'));
        $this->actingAs(User::factory()->create()->fresh())->patch('/projects/'.$project->id, ['name' => 'Stolen'])->assertNotFound();
    }

    public function test_development_project_links_owner_device_and_workspace_metadata(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $foundation = new Foundation;
        $ownerDevice = $foundation->registerDevice($owner->id, 'Laptop');
        $otherDevice = $foundation->registerDevice($other->id, 'Stranger');

        $this->actingAs($owner->fresh())->post('/projects', [
            'name' => 'Web App',
            'project_type' => 'development',
            'device_id' => $ownerDevice['id'],
            'workspace_path' => '/home/owner/code/app',
            'workspace_summary' => [
                'technologies' => ['Laravel', 'React'],
                'instructions' => ['AGENTS.md'],
                'skills' => ['laravel-suite'],
                'git' => ['is_repo' => true, 'branch' => 'main', 'changed_count' => 1],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('ai_projects', [
            'user_id' => $owner->id,
            'name' => 'Web App',
            'project_type' => 'development',
            'device_id' => $ownerDevice['id'],
            'workspace_path' => '/home/owner/code/app',
        ]);

        // Cross-owner device selection is refused.
        $this->actingAs($owner->fresh())->post('/projects', [
            'name' => 'Bad Device',
            'project_type' => 'development',
            'device_id' => $otherDevice['id'],
        ])->assertSessionHasErrors('device_id');

        $this->actingAs($owner->fresh())->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('projects/index')
            ->where('workspaceSchemaReady', true)
            ->where('projects.data.0.project_type', 'development')
            ->where('projects.data.0.workspace_summary.technologies.0', 'Laravel'));
    }
}
