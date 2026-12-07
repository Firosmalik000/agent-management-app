<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_enrollment_requires_session_and_password_confirmation(): void
    {
        $this->postJson('/api/v1/devices', ['name' => 'Linux'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/api/v1/devices', ['name' => 'Linux'])->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/devices', ['name' => 'Linux'])->assertCreated()->assertJsonStructure(['id', 'token']);
    }

    public function test_enrollment_validates_fields_and_limits_requests(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson('/api/v1/devices', ['name' => str_repeat('a', 101)])->assertUnprocessable();
        $this->postJson('/api/v1/devices', ['name' => 'Linux', 'user_id' => 999])->assertUnprocessable();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/devices', ['name' => 'Linux'])->assertCreated();
        }
        $this->postJson('/api/v1/devices', ['name' => 'Linux'])->assertTooManyRequests();
    }

    public function test_bearer_heartbeat_and_owner_scoped_revocation(): void
    {
        $service = new Foundation;
        $owner = User::factory()->create();
        $device = $service->registerDevice($owner->id, 'Linux');
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson('/api/v1/device/heartbeat')->assertUnauthorized();
        $this->deleteJson('/api/v1/devices/'.$device['id'])->assertNoContent();
        $this->withToken($device['token'])->postJson('/api/v1/device/heartbeat')->assertOk()
            ->assertJsonPath('device_id', $device['id'])->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($owner)->deleteJson('/api/v1/devices/'.$device['id'])->assertNoContent();
        $this->postJson('/api/v1/device/heartbeat')->assertUnauthorized();
    }

    public function test_expired_invalid_and_oversized_device_requests_are_rejected(): void
    {
        $device = (new Foundation)->registerDevice(User::factory()->create()->id, 'Linux');
        $this->withToken('invalid')->postJson('/api/v1/device/heartbeat')->assertUnauthorized();
        $this->withToken($device['token'])->postJson('/api/v1/device/heartbeat', ['data' => str_repeat('a', 2100)])->assertStatus(413);
        $this->postJson('/api/v1/device/heartbeat', ['user_id' => 1])->assertUnprocessable();
        $this->travel(31)->days();
        $this->postJson('/api/v1/device/heartbeat')->assertUnauthorized();
    }

    public function test_heartbeat_is_rate_limited_even_for_invalid_credentials(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->withToken('invalid')->postJson('/api/v1/device/heartbeat')->assertUnauthorized();
        }
        $this->postJson('/api/v1/device/heartbeat')->assertTooManyRequests();
    }
}
