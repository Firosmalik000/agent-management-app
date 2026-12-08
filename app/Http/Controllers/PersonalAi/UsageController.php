<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\Resources;
use App\Services\PersonalAi\Router;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UsageController extends Controller
{
    public function index(Request $request, Resources $resources, Router $router): Response
    {
        $owner = $request->user()->id;

        $tasks = DB::table('ai_tasks')
            ->where('user_id', $owner)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get(['id', 'status', 'execution_settings', 'created_at']);

        $taskIds = $tasks->pluck('id')->all();
        $checkpoints = $taskIds
            ? DB::table('ai_task_checkpoints')
                ->whereIn('task_id', $taskIds)
                ->orderByDesc('revision')
                ->get(['task_id', 'summary'])
                ->groupBy('task_id')
            : collect();

        $totalInput = 0;
        $totalOutput = 0;
        $byModel = [];

        foreach ($tasks as $task) {
            $settings = json_decode($task->execution_settings ?? '{}', true) ?? [];
            $summaryRaw = $checkpoints->get($task->id)?->first()?->summary;
            $parsed = is_string($summaryRaw) ? json_decode($summaryRaw, true) : null;
            $usage = is_array($parsed) ? ($parsed['usage'] ?? $parsed) : [];

            $modelKey = $settings['model'] ?? 'gpt-6-sol';
            $in = is_numeric($usage['input_tokens'] ?? null) ? (int) $usage['input_tokens'] : 0;
            $out = is_numeric($usage['output_tokens'] ?? null) ? (int) $usage['output_tokens'] : 0;
            $totalInput += $in;
            $totalOutput += $out;
            $byModel[$modelKey] ??= ['model' => $modelKey, 'requests' => 0, 'succeeded' => 0, 'failed' => 0, 'input_tokens' => 0, 'output_tokens' => 0];
            $byModel[$modelKey]['requests']++;
            if ($task->status === 'succeeded') {
                $byModel[$modelKey]['succeeded']++;
            } elseif (in_array($task->status, ['failed', 'interrupted'], true)) {
                $byModel[$modelKey]['failed']++;
            }
            $byModel[$modelKey]['input_tokens'] += $in;
            $byModel[$modelKey]['output_tokens'] += $out;
        }

        $decisions = $router->hasDecisionTable()
            ? DB::table('ai_routing_decisions')
                ->where('user_id', $owner)
                ->orderByDesc('created_at')
                ->limit(25)
                ->get(['id', 'selected_agent', 'selected_model_key', 'reasoning_effort', 'strategy', 'explanation', 'fallback_from_task_id', 'outcome', 'created_at'])
                ->all()
            : [];

        return Inertia::render('usage/index', [
            'accounts' => $resources->accounts($owner),
            'models' => $resources->models($owner),
            'summary' => [
                'tasks_count' => $tasks->count(),
                'input_tokens' => $totalInput,
                'output_tokens' => $totalOutput,
                'by_model' => array_values($byModel),
            ],
            'decisions' => $decisions,
        ]);
    }
}
