<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\ConversationRequest;
use App\Services\PersonalAi\Combos;
use App\Services\PersonalAi\Conversations;
use App\Services\PersonalAi\Devices;
use App\Services\PersonalAi\Foundation;
use App\Services\PersonalAi\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ConversationController extends Controller
{
    public function start(ConversationRequest $request, Conversations $service, Foundation $tasks): RedirectResponse
    {
        $id = $service->start(
            $request->user()->id,
            $request->validated('key'),
            $request->validated('content'),
            $tasks,
            $request->validated('model_id'),
            $request->validated('combo_id'),
            $request->validated('reasoning_effort'),
        );

        return redirect('/chat/'.$id);
    }

    public function index(Request $request, Conversations $service): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'archived' => ['sometimes', 'boolean'], 'project_id' => ['nullable', 'uuid']]);

        return response()->json($service->listing($request->user()->id, $data['search'] ?? null, $request->boolean('archived'), $data['project_id'] ?? null));
    }

    public function workspace(Request $request, Conversations $service, ?string $conversation = null): Response
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'archived' => ['sometimes', 'boolean'], 'project_id' => ['nullable', 'uuid']]);
        $owner = $request->user()->id;
        $history = $conversation === null ? ['conversation' => null, 'messages' => null, 'unsettled' => false, 'activity' => [], 'checkpoints' => []] : $service->read($owner, $conversation);

        return Inertia::render('chat/workspace', $history + [
            'files' => $conversation ? DB::table('ai_files')->where('user_id', $owner)->where('conversation_id', $conversation)->orderByDesc('created_at')->limit(50)->get(['id', 'name', 'mime', 'bytes', 'kind']) : [],
            'projects' => DB::table('ai_projects')->where('user_id', $owner)->orderBy('name')->limit(100)->get(['id', 'name']),
            'registeredModels' => (new Resources)->models($owner),
            'registeredCombos' => (new Combos)->listing($owner),
            'messageLimits' => ['characters' => Conversations::MESSAGE_CHARACTERS, 'bytes' => Conversations::MESSAGE_BYTES, 'contextBytes' => Conversations::CONTEXT_BYTES, 'envelopeBytes' => 16384],
            'submissionKey' => (string) Str::uuid(),
            'workspaceNavigation' => ['conversations' => $service->listing($owner, $data['search'] ?? null, $request->boolean('archived'), $data['project_id'] ?? null),
                'search' => $data['search'] ?? '', 'archived' => $request->boolean('archived')],
            'devices' => (new Devices)->listing($owner),
        ]);
    }

    public function store(ConversationRequest $request, Conversations $service): JsonResponse|RedirectResponse
    {
        $id = $service->create($request->user()->id, $request->validated('key'), $request->validated('title'), $request->validated('project_id'), $request->validated('model_id'));

        return $request->expectsJson() ? response()->json(['conversation_id' => $id], 201) : redirect('/chat/'.$id);
    }

    public function update(ConversationRequest $request, Conversations $service, string $conversation): JsonResponse|RedirectResponse
    {
        $changes = $request->safe()->only(['model_id', 'combo_id', 'reasoning_effort', 'title', 'intelligence_mode', 'autonomy_mode', 'execution_device_id', 'project_id']);
        if ($request->has('archived')) {
            $changes['archived_at'] = $request->boolean('archived') ? now() : null;
        }
        $service->update($request->user()->id, $conversation, $changes);

        return $request->expectsJson() ? response()->json(['conversation_id' => $conversation]) : redirect('/chat/'.$conversation);
    }

    public function show(Request $request, Conversations $service, string $conversation): JsonResponse
    {
        return response()->json($service->read($request->user()->id, $conversation));
    }

    public function send(ConversationRequest $request, Conversations $service, Foundation $tasks, string $conversation): JsonResponse|RedirectResponse
    {
        try {
            $id = $service->send($request->user()->id, $conversation,
                $request->validated('key'), $request->validated('content'), $tasks);
        } catch (HttpException $error) {
            if ($request->expectsJson() || $error->getStatusCode() !== 409) {
                throw $error;
            }
            throw ValidationException::withMessages(['content' => $error->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['task_id' => $id], 201) : redirect('/chat/'.$conversation);
    }
}
