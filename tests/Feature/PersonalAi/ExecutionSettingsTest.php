<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Conversations;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExecutionSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_selection_is_authoritative_and_settings_are_snapshotted(): void
    {
        $u = User::factory()->create();
        $f = new Foundation;
        $c = new Conversations;
        $a = $f->registerDevice($u->id, 'A');
        $b = $f->registerDevice($u->id, 'B');
        $foreign = $f->registerDevice(User::factory()->create()->id, 'Foreign');
        $id = $c->create($u->id, (string) Str::uuid(), 'Settings');
        $this->actingAs($u->fresh())->patch('/chat/'.$id, ['execution_device_id' => $foreign['id']])->assertUnprocessable();
        $this->patch('/chat/'.$id, ['execution_device_id' => $a['id'], 'intelligence_mode' => 'economy', 'autonomy_mode' => 'strict'])->assertRedirect();
        $task = $c->send($u->id, $id, (string) Str::uuid(), 'Device test', $f);
        $this->assertNull($f->claim($b['token']));
        $this->assertSame($task, $f->claim($a['token'])['task_id']);
        $settings = json_decode(DB::table('ai_tasks')->where('id', $task)->value('execution_settings'), true);
        $this->assertSame('economy', $settings['intelligence_mode']);
        $this->assertFalse($settings['paid_fallback']);
    }
}
