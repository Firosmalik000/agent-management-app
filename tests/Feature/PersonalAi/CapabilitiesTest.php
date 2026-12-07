<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    private function report(): array
    {
        return ['report' => ['protocol' => 1, 'os' => 'Linux', 'architecture' => 'x86_64',
            'python' => '3.14.8', 'execution_enabled' => false,
            'capabilities' => ['heartbeat', 'durable_outbox', 'reconciliation'], 'credential_backend' => 'posix-private-file']];
    }

    public function test_report_is_authenticated_scoped_and_timestamped_by_server(): void
    {
        $owner = User::factory()->create();
        $service = new Foundation;
        $device = $service->registerDevice($owner->id, 'Linux');
        $other = $service->registerDevice(User::factory()->create()->id, 'Other');
        $url = '/api/v1/device/capabilities';
        $this->postJson($url, $this->report())->assertUnauthorized();
        $this->withToken($device['token'])->postJson($url, $this->report())->assertOk()->assertJsonStructure(['received_at']);
        $this->postJson($url, $this->report())->assertOk();
        $this->assertSame($this->report()['report'], json_decode(DB::table('ai_devices')->where('id', $device['id'])->value('capabilities'), true));
        $this->assertNull(DB::table('ai_devices')->where('id', $other['id'])->value('capabilities'));
        $service->revokeDevice($owner->id, $device['id']);
        $this->postJson($url, $this->report())->assertUnauthorized();
    }

    public function test_unsupported_execution_permissions_and_payload_are_rejected(): void
    {
        $device = (new Foundation)->registerDevice(User::factory()->create()->id, 'Linux');
        $this->withToken($device['token']);
        foreach (['execution_enabled' => true, 'protocol' => 2, 'token' => 'secret', 'capabilities' => ['shell']] as $field => $value) {
            $report = $this->report();
            $report['report'][$field] = $value;
            $this->postJson('/api/v1/device/capabilities', $report)->assertUnprocessable();
        }
        $this->postJson('/api/v1/device/capabilities', ['report' => str_repeat('a', 2100)])->assertStatus(413);
    }

    public function test_invalid_reports_are_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/device/capabilities', $this->report())->assertUnauthorized();
        }
        $this->postJson('/api/v1/device/capabilities', $this->report())->assertTooManyRequests();
    }
}
