<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PairingTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_issues_hashed_code_and_device_exchanges_once(): void
    {
        $owner = User::factory()->create();
        $this->postJson('/api/v1/devices/pairings', ['name' => 'Linux'])->assertUnauthorized();
        $this->actingAs($owner)->postJson('/api/v1/devices/pairings', ['name' => 'Linux'])->assertStatus(423);
        $code = $this->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/devices/pairings', ['name' => 'Linux'])->assertCreated()->json('code');
        $this->assertDatabaseHas('ai_device_pairings', ['user_id' => $owner->id, 'code_hash' => hash('sha256', $code)]);
        $this->assertDatabaseCount('ai_devices', 0);
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/api/v1/device/exchange', ['code' => $code])->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('ai_devices', ['id' => $result->json('id'), 'user_id' => $owner->id, 'name' => 'Linux']);
        $this->withToken($result->json('token'))->postJson('/api/v1/device/heartbeat')->assertOk();
        $this->postJson('/api/v1/device/exchange', ['code' => $code])->assertUnauthorized();
        $this->assertDatabaseCount('ai_devices', 1);
    }

    public function test_expiry_unknown_codes_validation_and_override_rejection(): void
    {
        $pairing = (new Foundation)->createPairing(User::factory()->create()->id, 'Windows');
        $this->postJson('/api/v1/device/exchange', ['code' => 'short'])->assertUnprocessable();
        $this->postJson('/api/v1/device/exchange', ['code' => $pairing['code'], 'user_id' => 999])->assertUnprocessable();
        $this->postJson('/api/v1/device/exchange', ['code' => str_repeat('0', 32)])->assertUnauthorized();
        $this->travel(5)->minutes();
        $this->postJson('/api/v1/device/exchange', ['code' => $pairing['code']])->assertUnauthorized();
        $this->assertDatabaseCount('ai_devices', 0);
    }

    public function test_exchange_is_rate_limited_and_body_bounded(): void
    {
        $this->postJson('/api/v1/device/exchange', ['code' => str_repeat('a', 2100)])->assertStatus(413);
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/device/exchange', ['code' => str_repeat('0', 32)])->assertUnauthorized();
        }
        $this->postJson('/api/v1/device/exchange', ['code' => str_repeat('0', 32)])->assertTooManyRequests();
    }
}
