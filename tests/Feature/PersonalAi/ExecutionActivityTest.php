<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExecutionActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_deterministic_device_double_stream_is_ordered_bounded_and_fenced(): void
    {
        $f = new Foundation;
        $owner = User::factory()->create();
        $device = $f->registerDevice($owner->id, 'TEST DOUBLE device');
        $task = $f->submit($owner->id, 'stream-test', 'Synthetic transport test; no inference');
        $claim = $f->claim($device['token']);
        $url = '/api/v1/device/tasks/'.$task.'/progress';
        $data = ['attempt_id' => $claim['attempt_id'], 'sequence' => 1, 'kind' => 'response_delta', 'text' => "TEST DOUBLE 🙂\n"];
        $this->postJson($url, $data)->assertUnauthorized();
        $this->withToken($device['token'])->postJson($url, $data)->assertNoContent();
        $this->postJson($url, $data)->assertNoContent();
        $this->postJson($url, array_replace($data, ['text' => 'conflict']))->assertConflict();
        $this->postJson($url, array_replace($data, ['sequence' => 3]))->assertConflict();
        $this->postJson($url, array_replace($data, ['sequence' => 2, 'text' => str_repeat('🙂', 1025)]))->assertUnprocessable();
        $this->postJson($url, array_replace($data, ['attempt_id' => (string) Str::uuid()]))->assertConflict();
        $this->assertDatabaseCount('ai_task_updates', 1);
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'partial_text' => "TEST DOUBLE 🙂\n", 'result' => null]);
        $this->travel(61)->seconds();
        $this->postJson($url, array_replace($data, ['sequence' => 2]))->assertConflict();
    }

    public function test_cancel_request_acknowledgement_and_settlement_are_distinct(): void
    {
        $f = new Foundation;
        $owner = User::factory()->create();
        $device = $f->registerDevice($owner->id, 'TEST DOUBLE');
        $task = $f->submit($owner->id, 'cancel', 'No real inference');
        $this->actingAs(User::factory()->create()->fresh())->post('/tasks/'.$task.'/cancel')->assertNotFound();
        $claim = $f->claim($device['token']);
        $this->actingAs($owner->fresh())->post('/tasks/'.$task.'/cancel')->assertRedirect();
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'status' => 'claimed', 'cancel_acknowledged_at' => null]);
        $f->recordEvent($device['token'], $task, $claim['attempt_id'], (string) Str::uuid(), 'cancel_acknowledged');
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'status' => 'running']);
        $f->recordEvent($device['token'], $task, $claim['attempt_id'], (string) Str::uuid(), 'interrupted');
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'status' => 'interrupted']);
        $pending = $f->submit($owner->id, 'pending-cancel', 'Never execute');
        $f->requestCancellation($owner->id, $pending);
        $this->assertDatabaseHas('ai_tasks', ['id' => $pending, 'status' => 'cancelled']);
        $this->assertNull($f->claim($device['token']));
    }
}
