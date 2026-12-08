<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Conversations;
use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_chat_page_submission_reload_and_unknown_state(): void
    {
        $this->get('/chat')->assertRedirect('/login');
        $owner = User::factory()->create();
        $id = (string) Str::uuid();
        $this->actingAs($owner->fresh())->get('/chat')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('chat/workspace')->where('conversation', null)->where('unsettled', false));
        $this->post('/chat', ['key' => $id, 'title' => 'Web conversation'])->assertRedirect('/chat/'.$id);
        $this->post('/chat/'.$id.'/messages', ['key' => (string) Str::uuid(), 'content' => 'A real queued message'])
            ->assertRedirect('/chat/'.$id);
        $task = DB::table('ai_tasks')->where('conversation_id', $id)->value('id');
        $foundation = new Foundation;
        $device = $foundation->registerDevice($owner->id, 'Offline device');
        $foundation->claim($device['token'], (string) Str::uuid(), $task);
        $this->travel(61)->seconds();
        $this->get('/chat/'.$id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('chat/workspace')->where('conversation.id', $id)->where('unsettled', true)
            ->where('messages.data.0.status', 'unknown')->where('messages.data.1.content', 'A real queued message'));
        $this->post('/chat/'.$id.'/messages', ['key' => (string) Str::uuid(), 'content' => 'Unsafe retry'])
            ->assertSessionHasErrors('content');
        $this->actingAs(User::factory()->create()->fresh())->get('/chat/'.$id)->assertNotFound();
    }

    public function test_long_composer_input_retains_utf8_and_context_budgets(): void
    {
        $owner = User::factory()->create();
        $c = new Conversations;
        $id = $c->create($owner->id, (string) Str::uuid(), 'Long message');
        $this->actingAs($owner->fresh())->postJson('/api/v1/conversations/'.$id.'/messages',
            ['key' => (string) Str::uuid(), 'content' => str_repeat('a', 5000)])->assertCreated();
        $second = $c->create($owner->id, (string) Str::uuid(), 'Unicode budget');
        $payload = json_encode(['key' => (string) Str::uuid(), 'content' => str_repeat('🙂', 1800)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->call('POST', '/api/v1/conversations/'.$second.'/messages', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $payload)->assertUnprocessable();
        $this->assertDatabaseCount('ai_tasks', 1);
    }

    public function test_empty_workspace_starts_conversation_and_queues_once_without_execution(): void
    {
        $owner = User::factory()->create();
        $key = (string) Str::uuid();
        $data = ['key' => $key, 'content' => 'Deterministic start test; no provider'];
        $this->actingAs($owner->fresh())->post('/chat/start', $data)->assertRedirect('/chat/'.$key);
        $this->post('/chat/start', $data)->assertRedirect('/chat/'.$key);
        $this->assertDatabaseCount('ai_tasks', 1);
        $this->assertDatabaseCount('ai_messages', 2);
        $this->assertDatabaseHas('ai_tasks', ['conversation_id' => $key, 'status' => 'pending', 'device_id' => null]);
    }

    public function test_owner_conversation_lifecycle_and_cross_owner_isolation(): void
    {
        $owner = User::factory()->create();
        $id = (string) Str::uuid();
        $url = '/api/v1/conversations';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($owner)->postJson($url, ['key' => $id, 'title' => 'Research'])->assertCreated()->assertJsonPath('conversation_id', $id);
        $this->postJson($url, ['key' => $id, 'title' => 'Research'])->assertCreated();
        $this->assertDatabaseCount('ai_conversations', 1);
        $this->getJson($url.'?search=Research')->assertOk()->assertJsonPath('data.0.id', $id)->assertHeader('Cache-Control', 'no-store, private');
        $this->patchJson($url.'/'.$id, ['title' => 'Renamed', 'archived' => true])->assertOk();
        $this->getJson($url)->assertJsonCount(0, 'data');
        $this->getJson($url.'?archived=1')->assertJsonPath('data.0.title', 'Renamed');
        $this->actingAs(User::factory()->create());
        $this->getJson($url.'/'.$id)->assertNotFound();
        $this->patchJson($url.'/'.$id, ['title' => 'Stolen'])->assertNotFound();
        $this->postJson($url.'/'.$id.'/messages', ['key' => (string) Str::uuid(), 'content' => 'Intrusion'])->assertNotFound();
        $this->getJson($url.'?archived=1')->assertJsonCount(0, 'data');
    }

    public function test_persistent_multi_turn_mapping_context_and_duplicate_fences(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $conversations = new Conversations;
        $foundation = new Foundation;
        $id = $conversations->create($owner->id, (string) Str::uuid(), 'Remember');
        $url = '/api/v1/conversations/'.$id.'/messages';
        $key = (string) Str::uuid();
        $data = ['key' => $key, 'content' => 'My reference is 東京-42'];
        $task = $this->postJson($url, $data)->assertCreated()->json('task_id');
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('task_id', $task);
        $this->postJson($url, ['key' => $key, 'content' => 'Changed'])->assertConflict();
        $this->postJson($url, ['key' => (string) Str::uuid(), 'content' => 'Next'])->assertConflict();
        $device = $foundation->registerDevice($owner->id, 'Local');
        $claim = $foundation->claim($device['token'], (string) Str::uuid(), $task);
        $foundation->deliver($device['token'], $task, $claim['attempt_id'], 'completion', (string) Str::uuid(), 'Remembered 東京-42.', 'succeeded');
        $next = $conversations->send($owner->id, $id, (string) Str::uuid(), 'What is my reference?', $foundation);
        $context = DB::table('ai_tasks')->where('id', $next)->value('objective');
        $this->assertStringContainsString('My reference is 東京-42', $context);
        $this->assertStringContainsString('Remembered 東京-42.', $context);
        $this->assertStringContainsString('What is my reference?', $context);
        $this->assertDatabaseCount('ai_tasks', 2);
        $this->assertDatabaseCount('ai_messages', 4);
        $this->getJson('/api/v1/conversations/'.$id)->assertOk()
            ->assertJsonPath('messages.data.0.task_id', $next)
            ->assertJsonPath('messages.data.2.content', 'Remembered 東京-42.')
            ->assertJsonPath('messages.data.2.attempt_id', $claim['attempt_id']);
        $this->travel(61)->seconds();
        $this->postJson($url, ['key' => (string) Str::uuid(), 'content' => 'Unknown must not retry'])->assertConflict();
    }

    public function test_archived_conversation_blocks_new_work_but_preserves_retry_receipt(): void
    {
        $owner = User::factory()->create();
        $service = new Conversations;
        $id = $service->create($owner->id, (string) Str::uuid(), 'Archive');
        $key = (string) Str::uuid();
        $task = $service->send($owner->id, $id, $key, 'Original', new Foundation);
        $service->update($owner->id, $id, ['archived_at' => now()]);
        $this->assertSame($task, $service->send($owner->id, $id, $key, 'Original', new Foundation));
        $this->actingAs($owner)->postJson('/api/v1/conversations/'.$id.'/messages', ['key' => (string) Str::uuid(), 'content' => 'New'])->assertConflict();
    }

    public function test_long_result_unicode_budget_replay_conflict_and_device_fencing(): void
    {
        $owner = User::factory()->create();
        $service = new Conversations;
        $foundation = new Foundation;
        $id = $service->create($owner->id, (string) Str::uuid(), 'Long response');
        $task = $service->send($owner->id, $id, (string) Str::uuid(), 'Answer', $foundation);
        $device = $foundation->registerDevice($owner->id, 'Linux');
        $claimKey = (string) Str::uuid();
        $claim = $foundation->claim($device['token'], $claimKey, $task);
        $text = str_repeat('🙂漢字"\\'."\n", 12000);
        $this->assertLessThan(Foundation::RESULT_BYTES, strlen($text));
        $data = ['attempt_id' => $claim['attempt_id'], 'key' => (string) Str::uuid(), 'text' => $text, 'status' => 'succeeded'];
        $url = '/api/v1/device/tasks/'.$task.'/result';
        $this->postJson($url, $data)->assertUnauthorized();
        $this->withToken($foundation->registerDevice($owner->id, 'Other')['token'])->postJson($url, $data)->assertConflict();
        $this->withToken($device['token'])->postJson($url, array_replace($data, ['text' => str_repeat('🙂', 65537)]))->assertUnprocessable();
        $this->postJson($url, $data)->assertNoContent();
        $this->travel(61)->seconds();
        $this->postJson($url, $data)->assertNoContent();
        $this->postJson($url, array_replace($data, ['text' => 'Changed']))->assertConflict();
        $stored = DB::table('ai_messages')->where('task_id', $task)->where('role', 'assistant')->value('content');
        $this->assertSame(hash('sha256', $text), hash('sha256', $stored ?? ''));
        $this->getJson('/api/v1/device/tasks/claims/'.$claimKey)->assertOk()->assertJsonPath('claim.completion.text', fn ($value) => hash('sha256', $value) === hash('sha256', $text));
        $this->postJson('/api/v1/device/tasks/'.$task.'/completion', $data)->assertStatus(413);
        $next = $service->send($owner->id, $id, (string) Str::uuid(), 'Continue', $foundation);
        $this->assertLessThanOrEqual(8000, strlen(DB::table('ai_tasks')->where('id', $next)->value('objective')));
    }

    public function test_expired_lease_renewal_requires_same_mapped_device_attempt_and_nonterminal_task(): void
    {
        $foundation = new Foundation;
        $owner = User::factory()->create();
        $device = $foundation->registerDevice($owner->id, 'Linux');
        $task = $foundation->submit($owner->id, (string) Str::uuid(), 'Original');
        $claim = $foundation->claim($device['token'], (string) Str::uuid(), $task);
        $url = '/api/v1/device/tasks/'.$task;
        $data = ['attempt_id' => $claim['attempt_id'], 'session_id' => 'local-original'];
        $this->withToken($device['token'])->postJson($url.'/lease', $data)->assertConflict();
        $this->postJson($url.'/session', $data)->assertNoContent();
        $this->travel(61)->seconds();
        $this->postJson($url.'/lease', array_replace($data, ['session_id' => 'local-other']))->assertConflict();
        $this->withToken($foundation->registerDevice($owner->id, 'Other')['token'])->postJson($url.'/lease', $data)->assertConflict();
        $this->withToken($device['token'])->postJson($url.'/lease', $data)->assertNoContent();
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'attempt_id' => $claim['attempt_id'], 'status' => 'claimed']);
        $foundation->deliver($device['token'], $task, $claim['attempt_id'], 'completion', (string) Str::uuid(), 'Recovered original', 'succeeded');
        $this->postJson($url.'/lease', $data)->assertConflict();
    }

    public function test_session_mapping_is_immutable_and_bound_to_original_device_attempt(): void
    {
        $foundation = new Foundation;
        $owner = User::factory()->create();
        $device = $foundation->registerDevice($owner->id, 'Linux');
        $task = $foundation->submit($owner->id, (string) Str::uuid(), 'Session');
        $claim = $foundation->claim($device['token'], (string) Str::uuid(), $task);
        $data = ['attempt_id' => $claim['attempt_id'], 'session_id' => 'local-original'];
        $url = '/api/v1/device/tasks/'.$task.'/session';
        $this->withToken($device['token'])->postJson($url, $data)->assertNoContent();
        $this->postJson($url, $data)->assertNoContent();
        $this->postJson($url, array_replace($data, ['session_id' => 'local-other']))->assertConflict();
        $this->postJson($url, array_replace($data, ['attempt_id' => (string) Str::uuid()]))->assertConflict();
        $this->assertDatabaseHas('ai_tasks', ['id' => $task, 'hermes_session_id' => 'local-original']);
    }
}
