<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\SubmitTaskRequest;
use App\Services\PersonalAi\Foundation;
use App\Services\PersonalAi\Router;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OwnerTaskController extends Controller
{
    public function cancel(Request $request, Foundation $foundation, string $task): RedirectResponse
    {
        $foundation->requestCancellation($request->user()->id, $task);

        return back();
    }

    public function failover(Request $request, Router $router, string $task): RedirectResponse
    {
        $result = $router->planFailover($request->user()->id, $task);
        if (! $result['handed_over']) {
            return back()->with('status', 'No compatible non-rate-limited alternative is currently available; checkpoint preserved.');
        }

        return back()->with('success', 'Handed over unfinished work via structured checkpoint.');
    }

    public function create(): Response
    {
        return Inertia::render('tasks/create', ['submissionKey' => (string) Str::uuid()]);
    }

    public function store(SubmitTaskRequest $request, Foundation $foundation): RedirectResponse
    {
        $id = $foundation->submit($request->user()->id,
            $request->validated('key'), $request->validated('objective'));

        return redirect('/tasks/'.$id);
    }

    public function show(Request $request, string $task): Response
    {
        $record = DB::table('ai_tasks')
            ->where('id', $task)->where('user_id', $request->user()->id)
            ->first(['id', 'objective', 'status', 'result', 'updated_at']);
        abort_unless($record, 404);

        return Inertia::render('tasks/show', ['task' => (array) $record,
            'checkpoint' => DB::table('ai_task_checkpoints')->where('task_id', $task)->orderByDesc('revision')->value('summary'),
            'events' => DB::table('ai_task_events')->where('task_id', $task)->orderByDesc('id')->limit(20)->get(['kind', 'created_at'])]);
    }

    public function __invoke(SubmitTaskRequest $request, Foundation $foundation): JsonResponse
    {
        return response()->json(['task_id' => $foundation->submit($request->user()->id,
            $request->validated('key'), $request->validated('objective'))], 201);
    }
}
