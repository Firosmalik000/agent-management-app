<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaskDeviceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_target_does_not_claim_other_pending_work(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $older = $service->submit($owner->id, 'older', 'Do not execute');
        $target = $service->submit($owner->id, 'target', 'PoC');
        $key = (string) Str::uuid();
        $this->withToken($device['token'])->postJson('/api/v1/device/tasks/claim', ['key' => $key, 'task_id' => $target])
            ->assertJsonPath('claim.task_id', $target);
        $this->postJson('/api/v1/device/tasks/claim', ['key' => $key, 'task_id' => $older])->assertConflict();
        $foreign = $service->submit(User::factory()->create()->id, 'foreign', 'Foreign');
        $this->postJson('/api/v1/device/tasks/claim', ['key' => (string) Str::uuid(), 'task_id' => $foreign])->assertJsonPath('claim', null);
        $this->assertDatabaseHas('ai_tasks', ['id' => $older, 'status' => 'pending']);
    }

    public function test_raw_utf8_completion_fits_existing_delivery_budget(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $task = $service->submit($owner->id, 'unicode', 'Research');
        $claim = $service->claim($device['token']);
        $text = str_repeat('🙂', 250);
        $raw = json_encode(['attempt_id' => $claim['attempt_id'], 'key' => (string) Str::uuid(),
            'status' => 'succeeded', 'text' => $text], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertLessThanOrEqual(2048, strlen($raw));
        $this->call('POST', '/api/v1/device/tasks/'.$task.'/completion', [], [], [],
            ['HTTP_AUTHORIZATION' => 'Bearer '.$device['token'], 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $raw)
            ->assertNoContent();
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'result' => $text]);
        $this->call('POST', '/api/v1/device/tasks/'.$task.'/completion', [], [], [],
            ['HTTP_AUTHORIZATION' => 'Bearer '.$device['token'], 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], str_repeat('x', 2049))
            ->assertStatus(413);
    }

    public function test_delivery_retries_conflicts_and_terminal_fencing(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $task = $service->submit($owner->id, 'one', 'Research');
        $key = (string) Str::uuid();
        $this->postJson('/api/v1/device/tasks/claim', ['key' => $key])->assertUnauthorized();
        $this->withToken($device['token']);
        $claim = $this->postJson('/api/v1/device/tasks/claim', ['key' => $key])->assertOk()->json('claim');
        $this->postJson('/api/v1/device/tasks/claim', ['key' => $key])->assertJsonPath('claim.attempt_id', $claim['attempt_id']);
        $url = '/api/v1/device/tasks/'.$task;
        $base = ['attempt_id' => $claim['attempt_id']];
        $event = $base + ['event_id' => (string) Str::uuid(), 'kind' => 'started'];
        $this->postJson($url.'/event', $event)->assertNoContent();
        $this->postJson($url.'/event', $event)->assertNoContent();
        $checkpoint = $base + ['revision' => 1, 'text' => 'Progress'];
        $this->postJson($url.'/checkpoint', $checkpoint)->assertNoContent();
        $this->postJson($url.'/checkpoint', $checkpoint)->assertNoContent();
        $this->postJson($url.'/checkpoint', array_replace($checkpoint, ['text' => 'Conflict']))->assertConflict();
        $completion = $base + ['key' => (string) Str::uuid(), 'status' => 'succeeded', 'text' => 'Result'];
        $this->postJson($url.'/completion', $completion)->assertNoContent();
        $this->postJson($url.'/completion', $completion)->assertNoContent();
        $this->postJson($url.'/completion', array_replace($completion, ['text' => 'Changed']))->assertConflict();
        $this->postJson($url.'/event', $base + ['event_id' => (string) Str::uuid(), 'kind' => 'heartbeat'])->assertConflict();
        $this->assertDatabaseCount('ai_task_events', 1);
        $this->assertDatabaseCount('ai_task_checkpoints', 1);
    }

    public function test_authorization_expiry_and_validation(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $task = $service->submit($owner->id, 'one', 'Research');
        $claim = $service->claim($device['token']);
        $payload = ['attempt_id' => $claim['attempt_id'], 'revision' => 1, 'text' => 'Progress'];
        $url = '/api/v1/device/tasks/'.$task.'/checkpoint';
        $other = $service->registerDevice(User::factory()->create()->id, 'Other');
        $this->withToken($other['token'])->postJson($url, $payload)->assertConflict();
        $this->withToken($device['token'])->postJson($url, array_replace($payload, ['revision' => 0]))->assertUnprocessable();
        $this->postJson($url, array_replace($payload, ['attempt_id' => (string) Str::uuid()]))->assertConflict();
        $this->travel(60)->seconds();
        $this->postJson($url, $payload)->assertConflict();
    }

    public function test_polling_rate_limit_and_revoked_authentication(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $this->withToken($device['token']);
        $service->revokeDevice($owner->id, $device['id']);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/device/tasks/claim', ['key' => (string) Str::uuid()])->assertUnauthorized();
        }
        $this->postJson('/api/v1/device/tasks/claim', ['key' => (string) Str::uuid()])->assertTooManyRequests();
    }
}
