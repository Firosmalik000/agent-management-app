<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\AdapterCatalog;
use App\Services\PersonalAi\Artifacts;
use App\Services\PersonalAi\Skills;
use App\Services\PersonalAi\WorkflowRunner;
use App\Services\PersonalAi\Workflows;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorkflowController extends Controller
{
    public function index(Request $r, Workflows $workflows, AdapterCatalog $catalog, Skills $skills, Artifacts $artifacts): Response
    {
        $owner = $r->user()->id;
        $view = $r->query('view', 'workflows');
        $activeView = in_array($view, ['workflows', 'tasks', 'approvals', 'adapters'], true) ? $view : 'workflows';

        return Inertia::render('workflows/index', [
            'workflows' => $workflows->list($owner),
            'adapters' => $catalog->catalog($owner),
            'projects' => DB::table('ai_projects')->where('user_id', $owner)->orderBy('name')->limit(100)->get(['id', 'name']),
            'skills' => $skills->list($owner),
            'artifacts' => $artifacts->list($owner),
            'initialView' => $activeView,
            'migrationPending' => ! $workflows->hasTables(),
        ]);
    }

    public function store(Request $r, Workflows $workflows)
    {
        $data = $r->validate([
            'objective' => 'required|string|max:4000',
            'title' => 'nullable|string|max:180',
            'project_id' => 'nullable|uuid',
            'conversation_id' => 'nullable|uuid',
            'combo_id' => 'nullable|uuid',
            'model_id' => 'nullable|uuid',
            'intelligence_mode' => 'nullable|in:fast,balanced,thorough',
            'max_parallel' => 'nullable|integer|min:1|max:4',
            'max_model_calls' => 'nullable|integer|min:2|max:20',
            'max_seconds' => 'nullable|integer|min:60|max:1800',
            'steps' => 'nullable|array|max:16',
        ]);

        $workflow = $workflows->plan($r->user()->id, $data);

        return back()->with('status', 'Workflow planned: '.$workflow['title']);
    }

    public function transitionStep(Request $r, Workflows $workflows, string $workflow, string $step)
    {
        $data = $r->validate([
            'action' => 'required|in:approve,start,complete,fail,skip,retry',
            'result_summary' => 'nullable|string|max:2000',
            'quality_score' => 'nullable|integer|min:0|max:100',
            'verification' => 'nullable|string|max:120',
            'artifact_name' => 'nullable|string|max:180',
            'artifact_type' => 'nullable|in:text,code,markdown,image,video,audio,document,dataset',
            'artifact_content' => 'nullable|string|max:65536',
            'output_artifact_ids' => 'nullable|array|max:10',
            'output_artifact_ids.*' => 'uuid',
        ]);

        $workflows->transitionStep($r->user()->id, $workflow, $step, $data['action'], $data);

        return back()->with('status', 'Workflow step updated.');
    }

    public function storeArtifact(Request $r, Workflows $workflows, Artifacts $artifacts, string $workflow)
    {
        $record = $workflows->get($r->user()->id, $workflow);
        $data = $r->validate([
            'name' => 'required|string|max:180',
            'artifact_type' => 'required|in:text,code,markdown,document,dataset',
            'content' => 'required|string|max:200000',
            'workflow_step_id' => 'nullable|uuid',
            'visibility' => 'nullable|in:local_only,synced',
        ]);

        $artifacts->createGenerated($r->user()->id, $data + [
            'conversation_id' => $record['conversation_id'],
            'project_id' => $record['project_id'],
            'workflow_id' => $record['id'],
        ]);

        return back()->with('status', 'Workflow artifact saved.');
    }

    public function run(Request $r, WorkflowRunner $runner, string $workflow)
    {
        $result = $runner->run($r->user()->id, $workflow);

        return back()->with('status', 'Workflow status: '.$result['status']);
    }

    public function verticalSlice(Request $r, WorkflowRunner $runner)
    {
        $data = $r->validate([
            'objective' => 'required|string|max:2000',
            'project_id' => 'nullable|uuid',
            'conversation_id' => 'nullable|uuid',
            'deliver_to_chat' => 'nullable|boolean',
        ]);

        $workflow = $runner->runDeterministicVerticalSlice($r->user()->id, $data);

        return back()->with('status', 'Deterministic slice finished: '.$workflow['status']);
    }

    public function cancel(Request $r, WorkflowRunner $runner, string $workflow)
    {
        $runner->cancel($r->user()->id, $workflow);

        return back()->with('status', 'Workflow cancelled.');
    }
}
