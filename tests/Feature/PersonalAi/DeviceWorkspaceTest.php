<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeviceWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_device_page_contains_no_tokens_and_requires_confirmation_for_pairing(): void
    {
        $f = new Foundation;
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $device = $f->registerDevice($owner->id, 'Owner Linux');
        $f->registerDevice($other->id, 'Foreign');
        $this->get('/devices')->assertRedirect('/login');
        $this->actingAs($owner->fresh())->get('/devices')->assertOk()->assertInertia(fn (Assert $p) => $p->component('devices/index')->has('devices', 1)->where('devices.0.name', 'Owner Linux')->missing('devices.0.token_hash')->where('devices.0.provider', 'unknown'));
        $this->postJson('/api/v1/devices/pairings', ['name' => 'New'])->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()])->postJson('/api/v1/devices/pairings', ['name' => 'New'])->assertCreated()->assertJsonStructure(['code', 'expires_at']);
    }

    public function test_runtime_report_is_observation_not_execution_authority(): void
    {
        $f = new Foundation;
        $owner = User::factory()->create();
        $device = $f->registerDevice($owner->id, 'Linux');
        $report = ['protocol' => 1, 'os' => 'Linux', 'architecture' => 'x86_64', 'python' => '3.14.0', 'execution_enabled' => false, 'capabilities' => ['heartbeat'], 'credential_backend' => 'posix-private-file', 'runtime' => ['mode' => 'explicit_task', 'execution_permission' => 'explicit_task_only', 'hermes' => 'launcher_present_not_probed', 'provider' => 'rate_limited']];
        $this->withToken($device['token'])->postJson('/api/v1/device/capabilities', ['report' => $report])->assertOk();
        $this->actingAs($owner->fresh())->get('/devices')->assertInertia(fn (Assert $p) => $p->where('devices.0.provider', 'rate_limited')->where('devices.0.availability', 'offline_or_not_started'));
        $report['execution_enabled'] = true;
        $this->postJson('/api/v1/device/capabilities', ['report' => $report])->assertUnprocessable();
    }
}
