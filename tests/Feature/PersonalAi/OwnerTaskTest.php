<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerTaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_submission_queues_once_and_redirects_to_owner_result(): void
    {
        $this->get('/tasks/create')->assertRedirect('/login');
        $this->post('/tasks', [])->assertRedirect('/login');
        $owner = User::factory()->create();
        $this->actingAs($owner->fresh())->get('/tasks/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tasks/create')
                ->where('submissionKey', fn ($key) => Str::isUuid($key)));
        $payload = ['key' => (string) Str::uuid(), 'objective' => str_repeat('界', 2000)];
        $response = $this->post('/tasks', $payload)->assertRedirect();
        $id = DB::table('ai_tasks')->sole()->id;
        $response->assertRedirect('/tasks/'.$id)->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/tasks', $payload)->assertRedirect('/tasks/'.$id);
        $this->assertDatabaseCount('ai_tasks', 1);
        $this->assertDatabaseHas('ai_tasks', ['id' => $id, 'user_id' => $owner->id, 'status' => 'pending', 'device_id' => null]);
        $this->get('/tasks/'.$id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('tasks/show')->where('task.status', 'pending')->where('task.result', null));
        $this->post('/tasks', array_replace($payload, ['objective' => 'Changed']))->assertConflict();
        $this->post('/tasks', $payload + ['status' => 'succeeded'])->assertSessionHasErrors('status');
        $this->post('/tasks', ['key' => (string) Str::uuid(), 'objective' => ''])->assertSessionHasErrors('objective');
        $this->post('/tasks', $payload)->assertTooManyRequests();
    }

    public function test_task_submission_is_owner_scoped_idempotent_and_pending(): void
    {
        $payload = ['key' => (string) Str::uuid(), 'objective' => 'Research a topic'];
        $this->postJson('/api/v1/tasks', $payload)->assertUnauthorized();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $id = $this->postJson('/api/v1/tasks', $payload)->assertCreated()->json('task_id');
        $this->postJson('/api/v1/tasks', $payload)->assertJsonPath('task_id', $id);
        $this->postJson('/api/v1/tasks', array_replace($payload, ['objective' => 'Changed']))->assertConflict();
        $this->postJson('/api/v1/tasks', $payload + ['user_id' => 999])->assertUnprocessable();
        $this->assertDatabaseHas('ai_tasks', ['id' => $id, 'user_id' => $owner->id, 'status' => 'pending', 'device_id' => null]);
        $this->postJson('/api/v1/tasks', $payload)->assertCreated();
        $this->postJson('/api/v1/tasks', $payload)->assertTooManyRequests();
    }
}
