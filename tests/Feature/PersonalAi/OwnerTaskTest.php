<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OwnerTaskTest extends TestCase
{
    use RefreshDatabase;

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
