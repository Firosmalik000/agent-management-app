<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskResultTest extends TestCase
{
    use RefreshDatabase;

    public function test_csr_default_does_not_enable_an_absent_ssr_runtime(): void
    {
        $this->assertFalse(config('inertia.ssr.enabled'));
    }

    public function test_result_page_is_owner_scoped(): void
    {
        $owner = User::factory()->create();
        $id = (new Foundation)->submit($owner->id, 'result-test', 'Test objective');
        DB::table('ai_tasks')->where('id', $id)->update(['status' => 'succeeded', 'result' => 'PHASE3_LINUX_POC_OK']);
        $this->get('/tasks/'.$id)->assertRedirect('/login');
        $this->actingAs(User::factory()->create()->fresh())->get('/tasks/'.$id)->assertNotFound();
        $this->actingAs($owner->fresh())->get('/tasks/'.$id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('tasks/show')->where('task.result', 'PHASE3_LINUX_POC_OK')->where('task.status', 'succeeded')->has('events', 0)->where('checkpoint', null));
    }
}
