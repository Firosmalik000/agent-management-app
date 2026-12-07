<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_hashed_device_token_and_revocation(): void
    {
        $service = new Foundation;
        $device = $service->registerDevice(User::factory()->create()->id, 'Linux');
        $this->assertDatabaseHas('ai_devices', ['id' => $device['id'], 'token_hash' => hash('sha256', $device['token'])]);
        $this->assertSame($device['id'], $service->heartbeat($device['token']));
        $service->revokeDevice(User::factory()->create()->id, $device['id']);
        $this->assertSame($device['id'], $service->heartbeat($device['token']));
        $service->revokeDevice(DB::table('ai_devices')->where('id', $device['id'])->value('user_id'), $device['id']);
        $this->expectException(HttpException::class);
        $service->heartbeat($device['token']);
    }

    public function test_claims_are_owner_scoped_and_not_reissued_after_expiry(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $otherDevice = $service->registerDevice($other->id, 'Windows');
        $task = $service->submit($owner->id, 'one', 'Research a topic');
        $this->assertSame($task, $service->submit($owner->id, 'one', 'Research a topic'));
        $this->assertNull($service->claim($otherDevice['token']));
        $claim = $service->claim($device['token']);
        $this->assertSame($task, $claim['task_id']);
        $this->assertNull($service->claim($device['token']));
        $this->travel(61)->seconds();
        $this->assertNull($service->claim($device['token']));
        $this->expectException(HttpException::class);
        $service->recordEvent($device['token'], $task, $claim['attempt_id'], (string) Str::uuid(), 'started');
    }

    public function test_event_retries_are_deduplicated_and_fenced(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $task = $service->submit($owner->id, 'one', 'A bounded task');
        $claim = $service->claim($device['token']);
        $event = (string) Str::uuid();
        $service->recordEvent($device['token'], $task, $claim['attempt_id'], $event, 'started');
        $service->recordEvent($device['token'], $task, $claim['attempt_id'], $event, 'started');
        $this->assertDatabaseCount('ai_task_events', 1);
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'status' => 'running']);
        $this->expectException(HttpException::class);
        $service->recordEvent($device['token'], $task, (string) Str::uuid(), (string) Str::uuid(), 'heartbeat');
    }

    public function test_submission_key_cannot_change_objective(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $service->submit($owner->id, 'one', 'First objective');
        $this->expectException(HttpException::class);
        $service->submit($owner->id, 'one', 'Different objective');
    }
}
