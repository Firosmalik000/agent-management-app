<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\Devices;
use App\Services\PersonalAi\Projects;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProjectController extends Controller
{
    public function index(Request $r, Projects $projects, Devices $devices)
    {
        return Inertia::render('projects/index', [
            'projects' => $projects->listing($r->user()->id),
            'devices' => $devices->listing($r->user()->id),
            'workspaceSchemaReady' => $projects->hasWorkspaceColumns(),
            'selectedProjectId' => $r->query('selected'),
        ]);
    }

    public function store(Request $r, Projects $projects)
    {
        $id = $projects->save($r->user()->id, $this->validated($r));

        return $r->boolean('open_workspace') ? redirect('/projects?selected='.$id) : back();
    }

    public function update(Request $r, Projects $projects, string $project)
    {
        $projects->save($r->user()->id, $this->validated($r), $project);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $r): array
    {
        return $r->validate([
            'id' => ['sometimes', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'project_type' => ['sometimes', 'string', 'in:general,development,creative'],
            'description' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'device_id' => ['nullable', 'uuid'],
            'workspace_path' => ['nullable', 'string', 'max:1024'],
            'workspace_summary' => ['nullable', 'array'],
            'workspace_summary.name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'workspace_summary.root' => ['sometimes', 'nullable', 'string', 'max:1024'],
            'workspace_summary.technologies' => ['sometimes', 'array', 'max:30'],
            'workspace_summary.technologies.*' => ['string', 'max:120'],
            'workspace_summary.instructions' => ['sometimes', 'array', 'max:20'],
            'workspace_summary.instructions.*' => ['string', 'max:120'],
            'workspace_summary.skills' => ['sometimes', 'array', 'max:40'],
            'workspace_summary.skills.*' => ['string', 'max:120'],
            'workspace_summary.git' => ['sometimes', 'array'],
        ]);
    }
}
