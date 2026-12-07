<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_recovers_checkpoint_and_completion_without_mutation(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $task = $service->submit($owner->id, 'one', 'Research');
        $key = (string) Str::uuid();
        $claim = $service->claim($device['token'], $key);
        $url = '/api/v1/device/tasks/claims/'.$key;
        $this->getJson($url)->assertUnauthorized();
        $this->withToken($device['token'])->getJson($url)->assertOk()->assertJsonPath('claim.task_id', $task)
            ->assertJsonPath('claim.lease_valid', true)->assertJsonPath('claim.checkpoint', null)
            ->assertHeader('Cache-Control', 'no-store, private');
        $service->deliver($device['token'], $task, $claim['attempt_id'], 'checkpoint', '1', 'Progress');
        $completion = (string) Str::uuid();
        $service->deliver($device['token'], $task, $claim['attempt_id'], 'completion', $completion, 'Result', 'succeeded');
        $before = (array) DB::table('ai_tasks')->where('id', $task)->first();
        $this->getJson($url)->assertOk()->assertJsonPath('claim.status', 'succeeded')
            ->assertJsonPath('claim.checkpoint.text', 'Progress')->assertJsonPath('claim.completion.key', $completion)
            ->assertJsonPath('claim.completion.text', 'Result')->assertJsonPath('claim.lease_valid', false)
            ->assertJsonPath('claim.reconciliation_required', false);
        $this->assertSame($before, (array) DB::table('ai_tasks')->where('id', $task)->first());
    }

    public function test_expired_claim_is_not_reissued_and_other_devices_cannot_read_it(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $service->submit($owner->id, 'one', 'Private objective');
        $key = (string) Str::uuid();
        $service->claim($device['token'], $key);
        $url = '/api/v1/device/tasks/claims/'.$key;
        foreach ([$owner->id, User::factory()->create()->id] as $id) {
            $other = $service->registerDevice($id, 'Other');
            $this->withToken($other['token'])->getJson($url)->assertOk()->assertExactJson(['claim' => null]);
        }
        $this->travel(60)->seconds();
        $this->withToken($device['token'])->getJson($url)->assertOk()->assertJsonPath('claim.lease_valid', false)
            ->assertJsonPath('claim.reconciliation_required', true)->assertJsonPath('claim.status', 'claimed');
        $this->assertNull($service->claim($device['token'], (string) Str::uuid()));
        $service->revokeDevice($owner->id, $device['id']);
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_validation_unknown_claim_and_rate_limit(): void
    {
        $device = (new Foundation)->registerDevice(User::factory()->create()->id, 'Linux');
        $url = '/api/v1/device/tasks/claims/'.Str::uuid();
        $this->withToken($device['token'])->getJson($url.'?token=invalid')->assertUnprocessable();
        $this->getJson('/api/v1/device/tasks/claims/not-a-uuid')->assertNotFound();
        for ($i = 0; $i < 29; $i++) {
            $this->getJson($url)->assertOk()->assertExactJson(['claim' => null]);
        }
        $this->getJson($url)->assertTooManyRequests();
    }
}
