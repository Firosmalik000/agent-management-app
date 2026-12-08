<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\SubmitTaskRequest;
use App\Services\PersonalAi\Foundation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OwnerTaskController extends Controller
{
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

        return Inertia::render('tasks/show', ['task' => (array) $record]);
    }

    public function __invoke(SubmitTaskRequest $request, Foundation $foundation): JsonResponse
    {
        return response()->json(['task_id' => $foundation->submit($request->user()->id,
            $request->validated('key'), $request->validated('objective'))], 201);
    }
}
