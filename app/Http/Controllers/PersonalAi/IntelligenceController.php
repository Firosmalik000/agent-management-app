<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\Artifacts;
use App\Services\PersonalAi\ImprovementService;
use App\Services\PersonalAi\Memory;
use App\Services\PersonalAi\Skills;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class IntelligenceController extends Controller
{
    public function index(Request $r, Memory $memory, Skills $skills, Artifacts $artifacts, ImprovementService $improvements): Response
    {
        $owner = $r->user()->id;
        $tab = $r->query('tab', 'memories');
        $activeTab = in_array($tab, ['memories', 'skills', 'artifacts', 'evidence'], true) ? $tab : 'memories';

        return Inertia::render('intelligence/index', [
            'memories' => $memory->list($owner),
            'skills' => $skills->list($owner),
            'evaluations' => $skills->evaluations($owner),
            'proposals' => $improvements->list($owner),
            'artifacts' => $artifacts->list($owner),
            'projects' => DB::table('ai_projects')->where('user_id', $owner)->orderBy('name')->limit(100)->get(['id', 'name']),
            'initialTab' => $activeTab,
            'migrationPending' => ! ($memory->hasTable() && $skills->hasTable() && $artifacts->hasUnifiedColumns()),
        ]);
    }

    public function storeMemory(Request $r, Memory $memory)
    {
        $data = $r->validate([
            'project_id' => 'nullable|uuid',
            'scope' => 'required|in:global,project,conversation,workflow',
            'kind' => 'required|in:preference,fact,decision,lesson,summary',
            'title' => 'required|string|max:160',
            'content' => 'required|string|max:4000',
            'tags' => 'nullable|array|max:10',
            'tags.*' => 'string|max:40',
            'pinned' => 'nullable|boolean',
            'confidence' => 'nullable|integer|min:10|max:100',
        ]);

        $memory->store($r->user()->id, $data);

        return back()->with('status', 'Memory saved.');
    }

    public function toggleMemoryPin(Request $r, Memory $memory, string $id)
    {
        $memory->togglePin($r->user()->id, $id);

        return back();
    }

    public function destroyMemory(Request $r, Memory $memory, string $id)
    {
        $memory->delete($r->user()->id, $id);

        return back();
    }

    public function syncSkills(Request $r, Skills $skills)
    {
        $data = $r->validate([
            'skills' => 'required|array|max:100',
            'skills.*.slug' => 'required|string|max:120',
            'skills.*.name' => 'nullable|string|max:160',
            'skills.*.description' => 'nullable|string|max:500',
            'skills.*.source_ecosystem' => 'required|string|max:48',
            'skills.*.source_path' => 'nullable|string|max:500',
            'skills.*.category' => 'nullable|string|max:48',
            'skills.*.instructions_excerpt' => 'nullable|string|max:1000',
            'skills.*.trigger_keywords' => 'nullable|array|max:24',
        ]);

        $skills->syncFromDiscovery($r->user()->id, $data['skills']);

        return back()->with('status', 'Skills registry synced.');
    }

    public function toggleSkill(Request $r, Skills $skills, string $skill)
    {
        $skills->toggle($r->user()->id, $skill);

        return back();
    }

    public function evaluateSkill(Request $r, Skills $skills)
    {
        $data = $r->validate([
            'skill_id' => 'nullable|uuid',
            'workflow_id' => 'nullable|uuid',
            'outcome' => 'required|in:passed,failed,partial,blocked',
            'quality_score' => 'required|integer|min:0|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $skills->recordEvaluation($r->user()->id, $data);

        return back()->with('status', 'Evaluation evidence recorded.');
    }

    public function storeArtifact(Request $r, Artifacts $artifacts)
    {
        $data = $r->validate([
            'name' => 'required|string|max:180',
            'artifact_type' => 'required|in:text,code,markdown,document,dataset',
            'content' => 'required|string|max:200000',
            'project_id' => 'nullable|uuid',
            'conversation_id' => 'nullable|uuid',
            'visibility' => 'nullable|in:local_only,synced',
        ]);

        $artifacts->createGenerated($r->user()->id, $data);

        return back()->with('status', 'Artifact saved.');
    }

    public function proposeImprovements(Request $r, ImprovementService $improvements)
    {
        $improvements->generateFromEvidence($r->user()->id);

        return back()->with('status', 'Checked execution evidence for policy improvements.');
    }

    public function decideImprovement(Request $r, ImprovementService $improvements, string $proposal)
    {
        $data = $r->validate(['decision' => 'required|in:approve,reject']);
        $improvements->decide($r->user()->id, $proposal, $data['decision']);

        return back()->with('status', 'Improvement proposal '.$data['decision'].'d.');
    }
}
