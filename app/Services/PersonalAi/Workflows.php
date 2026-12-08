<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Workflows
{
    public const STATUSES = ['planned', 'running', 'waiting_approval', 'succeeded', 'failed', 'cancelled', 'partial'];

    public const STEP_STATUSES = ['pending', 'ready', 'running', 'waiting_approval', 'succeeded', 'failed', 'skipped', 'blocked'];

    public function hasTables(): bool
    {
        return Schema::hasTable('ai_workflows') && Schema::hasTable('ai_workflow_steps');
    }

    public function list(int $owner): array
    {
        if (! $this->hasTables()) {
            return [];
        }

        $workflows = DB::table('ai_workflows')
            ->where('user_id', $owner)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        $ids = $workflows->pluck('id')->all();
        $stepsByWorkflow = $ids
            ? DB::table('ai_workflow_steps')
                ->whereIn('workflow_id', $ids)
                ->orderBy('position')
                ->get()
                ->groupBy('workflow_id')
            : collect();

        return $workflows->map(fn ($wf) => $this->serializeWorkflow($wf, $stepsByWorkflow->get($wf->id, collect())->all()))->all();
    }

    public function get(int $owner, string $id): array
    {
        abort_unless($this->hasTables(), 409, 'Run pending intelligence migrations before inspecting workflows.');
        $wf = DB::table('ai_workflows')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($wf, 404);
        $steps = DB::table('ai_workflow_steps')->where('workflow_id', $id)->orderBy('position')->get()->all();

        return $this->serializeWorkflow($wf, $steps);
    }

    public function plan(int $owner, array $input): array
    {
        abort_unless($this->hasTables(), 409, 'Run pending intelligence migrations before planning workflows.');

        $objective = trim((string) ($input['objective'] ?? ''));
        if ($objective === '' || mb_strlen($objective) > 4000) {
            throw ValidationException::withMessages(['objective' => 'Objective must be 1–4000 characters.']);
        }

        if (! empty($input['project_id'])) {
            abort_unless(DB::table('ai_projects')->where('id', $input['project_id'])->where('user_id', $owner)->exists(), 404);
        }
        if (! empty($input['conversation_id'])) {
            abort_unless(DB::table('ai_conversations')->where('id', $input['conversation_id'])->where('user_id', $owner)->exists(), 404);
        }

        $skills = (new Skills)->matchForObjective($owner, $objective, 3);
        $memories = (new Memory)->relevantFor($owner, $input['project_id'] ?? null, $objective);
        $decision = (new Router)->decide($owner, [
            'combo_id' => $input['combo_id'] ?? null,
            'model_id' => $input['model_id'] ?? null,
            'intelligence_mode' => $input['intelligence_mode'] ?? 'balanced',
        ]);

        $rawSteps = ! empty($input['steps']) && is_array($input['steps'])
            ? $input['steps']
            : $this->decomposeObjective($objective, $skills, $decision, ! empty($input['project_id']));

        $validatedSteps = $this->validateDag($rawSteps);
        $budget = [
            'max_steps' => max(count($validatedSteps), (int) ($input['max_steps'] ?? 8)),
            'max_parallel' => max(1, min(4, (int) ($input['max_parallel'] ?? 2))),
            'max_model_calls' => max(2, min(20, (int) ($input['max_model_calls'] ?? 10))),
            'max_seconds' => max(60, min(1800, (int) ($input['max_seconds'] ?? 300))),
            'spent_model_calls' => 0,
        ];

        $workflowId = (string) Str::uuid();
        $title = mb_substr(trim((string) ($input['title'] ?? $objective)), 0, 180);
        $hasApprovalGate = collect($validatedSteps)->contains(fn ($s) => $s['requires_approval']);

        return DB::transaction(function () use ($owner, $workflowId, $input, $title, $objective, $budget, $validatedSteps, $skills, $memories, $hasApprovalGate) {
            DB::table('ai_workflows')->insert([
                'id' => $workflowId,
                'user_id' => $owner,
                'conversation_id' => $input['conversation_id'] ?? null,
                'project_id' => $input['project_id'] ?? null,
                'title' => $title,
                'objective' => $objective,
                'status' => $hasApprovalGate ? 'planned' : 'running',
                'planner_agent' => 'hermes',
                'budget_json' => json_encode($budget, JSON_THROW_ON_ERROR),
                'workspace_lock_key' => ! empty($input['project_id']) ? 'project:'.$input['project_id'] : null,
                'summary' => sprintf('Planned %d step(s); %d matched skill(s), %d memory item(s).', count($validatedSteps), count($skills), count($memories)),
                'evaluation_json' => json_encode([
                    'matched_skills' => array_map(fn ($s) => ['id' => $s['id'], 'slug' => $s['slug']], $skills),
                    'memory_ids' => array_column($memories, 'id'),
                    'zero_paid_fallback' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($validatedSteps as $index => $step) {
                $isRoot = empty($step['depends_on']);
                $status = $isRoot ? ($step['requires_approval'] ? 'waiting_approval' : 'ready') : 'pending';
                DB::table('ai_workflow_steps')->insert([
                    'id' => (string) Str::uuid(),
                    'workflow_id' => $workflowId,
                    'position' => $index,
                    'step_key' => $step['step_key'],
                    'title' => $step['title'],
                    'description' => $step['description'] ?? null,
                    'capability' => $step['capability'],
                    'adapter_key' => $step['adapter_key'],
                    'model_key' => $step['model_key'] ?? null,
                    'skill_slugs_json' => json_encode($step['skill_slugs'], JSON_THROW_ON_ERROR),
                    'depends_on_json' => json_encode($step['depends_on'], JSON_THROW_ON_ERROR),
                    'parallel_group' => $step['parallel_group'] ?? null,
                    'requires_workspace_write' => $step['requires_workspace_write'],
                    'requires_approval' => $step['requires_approval'],
                    'status' => $status,
                    'input_artifact_ids_json' => json_encode([], JSON_THROW_ON_ERROR),
                    'output_artifact_ids_json' => json_encode([], JSON_THROW_ON_ERROR),
                    'evidence_json' => json_encode([], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->get($owner, $workflowId);
        });
    }

    public function transitionStep(int $owner, string $workflowId, string $stepId, string $action, array $payload = []): array
    {
        abort_unless($this->hasTables(), 409, 'Run pending intelligence migrations before updating workflow steps.');
        abort_unless(in_array($action, ['approve', 'start', 'complete', 'fail', 'skip', 'retry'], true), 422, 'Unsupported workflow step action.');

        return DB::transaction(function () use ($owner, $workflowId, $stepId, $action, $payload) {
            $wf = DB::table('ai_workflows')->where('id', $workflowId)->where('user_id', $owner)->lockForUpdate()->first();
            abort_unless($wf, 404);

            $steps = DB::table('ai_workflow_steps')->where('workflow_id', $workflowId)->orderBy('position')->lockForUpdate()->get();
            $target = $steps->firstWhere('id', $stepId);
            abort_unless($target, 404);

            $byKey = $steps->keyBy('step_key');
            $deps = json_decode($target->depends_on_json ?? '[]', true) ?: [];
            $depsSatisfied = collect($deps)->every(fn ($key) => in_array($byKey->get($key)?->status, ['succeeded', 'skipped'], true));

            if ($action === 'approve') {
                abort_unless($target->status === 'waiting_approval', 409, 'Step is not waiting for owner approval.');
                DB::table('ai_workflow_steps')->where('id', $stepId)->update([
                    'status' => $depsSatisfied ? 'ready' : 'pending',
                    'updated_at' => now(),
                ]);
            } elseif ($action === 'start') {
                abort_unless($depsSatisfied, 409, 'Upstream dependency steps have not completed.');
                abort_unless($target->status === 'ready', 409, 'Step must be ready before starting.');

                if ($target->requires_workspace_write) {
                    $writerBusy = $steps->contains(fn ($s) => $s->id !== $stepId && $s->requires_workspace_write && $s->status === 'running');
                    $projectLockBusy = $wf->workspace_lock_key
                        ? DB::table('ai_workflow_steps as ws')
                            ->join('ai_workflows as w', 'w.id', '=', 'ws.workflow_id')
                            ->where('w.user_id', $owner)
                            ->where('w.workspace_lock_key', $wf->workspace_lock_key)
                            ->where('ws.id', '!=', $stepId)
                            ->where('ws.requires_workspace_write', true)
                            ->where('ws.status', 'running')
                            ->exists()
                        : false;
                    abort_if($writerBusy || $projectLockBusy, 409, 'Workspace write lock active; only one workspace-writing step may run at a time.');
                }

                $budget = json_decode($wf->budget_json ?? '{}', true) ?: [];
                $spent = (int) ($budget['spent_model_calls'] ?? 0);
                $maxCalls = (int) ($budget['max_model_calls'] ?? 10);
                abort_if($spent >= $maxCalls, 422, 'Workflow model-call budget reached.');
                $budget['spent_model_calls'] = $spent + 1;

                DB::table('ai_workflows')->where('id', $workflowId)->update(['budget_json' => json_encode($budget, JSON_THROW_ON_ERROR), 'status' => 'running', 'updated_at' => now()]);
                DB::table('ai_workflow_steps')->where('id', $stepId)->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
            } elseif ($action === 'complete') {
                abort_unless(in_array($target->status, ['ready', 'running'], true), 409, 'Only ready or running steps can be completed.');
                abort_unless($depsSatisfied, 409, 'Upstream dependencies must settle first.');

                $outputIds = array_values(array_filter($payload['output_artifact_ids'] ?? [], fn ($v) => is_string($v) && $v !== ''));
                if (! empty($payload['artifact_content'])) {
                    $artifact = (new Artifacts)->createGenerated($owner, [
                        'name' => $payload['artifact_name'] ?? $target->step_key.'.md',
                        'artifact_type' => $payload['artifact_type'] ?? 'markdown',
                        'content' => (string) $payload['artifact_content'],
                        'conversation_id' => $wf->conversation_id,
                        'project_id' => $wf->project_id,
                        'workflow_id' => $workflowId,
                        'workflow_step_id' => $stepId,
                        'agent' => $target->adapter_key,
                        'model' => $target->model_key,
                        'skills' => json_decode($target->skill_slugs_json ?? '[]', true) ?: [],
                    ]);
                    $outputIds[] = $artifact['id'];
                }

                $qualityScore = isset($payload['quality_score']) ? max(0, min(100, (int) $payload['quality_score'])) : 90;
                $evidence = [
                    'quality_score' => $qualityScore,
                    'verification' => $payload['verification'] ?? 'step_completed',
                    'output_count' => count($outputIds),
                ];

                DB::table('ai_workflow_steps')->where('id', $stepId)->update([
                    'status' => 'succeeded',
                    'output_artifact_ids_json' => json_encode(array_values(array_unique($outputIds)), JSON_THROW_ON_ERROR),
                    'result_summary' => isset($payload['result_summary']) ? mb_substr((string) $payload['result_summary'], 0, 2000) : 'Completed cleanly.',
                    'evidence_json' => json_encode($evidence, JSON_THROW_ON_ERROR),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->recordStepSkillEvaluation($owner, $wf, $target, 'passed', $qualityScore, $payload['result_summary'] ?? null, $evidence);
            } elseif ($action === 'fail') {
                DB::table('ai_workflow_steps')->where('id', $stepId)->update([
                    'status' => 'failed',
                    'result_summary' => isset($payload['result_summary']) ? mb_substr((string) $payload['result_summary'], 0, 2000) : 'Step failed or blocked.',
                    'evidence_json' => json_encode(['error' => $payload['error'] ?? 'execution_failed'], JSON_THROW_ON_ERROR),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->recordStepSkillEvaluation($owner, $wf, $target, 'failed', 20, $payload['result_summary'] ?? 'Step failed');
            } elseif ($action === 'skip') {
                abort_unless(in_array($target->status, ['pending', 'ready', 'waiting_approval'], true), 409, 'Running or finished steps cannot be skipped.');
                DB::table('ai_workflow_steps')->where('id', $stepId)->update(['status' => 'skipped', 'completed_at' => now(), 'updated_at' => now()]);
            } elseif ($action === 'retry') {
                abort_unless(in_array($target->status, ['failed', 'blocked'], true), 409, 'Only failed or blocked steps can be reset for retry.');
                DB::table('ai_workflow_steps')->where('id', $stepId)->update([
                    'status' => $depsSatisfied ? ($target->requires_approval ? 'waiting_approval' : 'ready') : 'pending',
                    'completed_at' => null,
                    'updated_at' => now(),
                ]);
            }

            $this->reconcileGraph($workflowId);

            return $this->get($owner, $workflowId);
        });
    }

    private function reconcileGraph(string $workflowId): void
    {
        $steps = DB::table('ai_workflow_steps')->where('workflow_id', $workflowId)->orderBy('position')->get();
        $byKey = $steps->keyBy('step_key');

        foreach ($steps as $step) {
            if (! in_array($step->status, ['pending', 'blocked'], true)) {
                continue;
            }
            $deps = json_decode($step->depends_on_json ?? '[]', true) ?: [];
            $depRows = collect($deps)->map(fn ($key) => $byKey->get($key))->filter();

            if ($depRows->contains(fn ($d) => in_array($d->status, ['failed', 'blocked'], true))) {
                DB::table('ai_workflow_steps')->where('id', $step->id)->update(['status' => 'blocked', 'updated_at' => now()]);

                continue;
            }

            if ($depRows->every(fn ($d) => in_array($d->status, ['succeeded', 'skipped'], true))) {
                $inputArtifacts = $depRows
                    ->flatMap(fn ($d) => json_decode($d->output_artifact_ids_json ?? '[]', true) ?: [])
                    ->unique()
                    ->values()
                    ->all();
                DB::table('ai_workflow_steps')->where('id', $step->id)->update([
                    'status' => $step->requires_approval ? 'waiting_approval' : 'ready',
                    'input_artifact_ids_json' => json_encode($inputArtifacts, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }
        }

        $refreshed = DB::table('ai_workflow_steps')->where('workflow_id', $workflowId)->get();
        $statuses = $refreshed->pluck('status');
        $wfStatus = 'running';
        if ($statuses->contains('failed')) {
            $wfStatus = $statuses->contains('succeeded') ? 'partial' : 'failed';
        } elseif ($statuses->every(fn ($s) => in_array($s, ['succeeded', 'skipped'], true))) {
            $wfStatus = 'succeeded';
        } elseif ($statuses->contains('waiting_approval') && ! $statuses->contains('running') && ! $statuses->contains('ready')) {
            $wfStatus = 'waiting_approval';
        }

        DB::table('ai_workflows')->where('id', $workflowId)->update(['status' => $wfStatus, 'updated_at' => now()]);
    }

    private function recordStepSkillEvaluation(int $owner, object $wf, object $step, string $outcome, int $score, ?string $notes = null, array $evidence = []): void
    {
        $skillsService = new Skills;
        if (! $skillsService->hasEvaluationTable()) {
            return;
        }
        $slugs = json_decode($step->skill_slugs_json ?? '[]', true) ?: [];
        if (! $slugs) {
            $skillsService->recordEvaluation($owner, [
                'workflow_id' => $wf->id,
                'workflow_step_id' => $step->id,
                'outcome' => $outcome,
                'quality_score' => $score,
                'notes' => $notes,
                'evidence' => $evidence,
            ]);

            return;
        }

        $skillIds = DB::table('ai_skills')->where('user_id', $owner)->whereIn('slug', $slugs)->pluck('id')->all();
        foreach ($skillIds as $skillId) {
            $skillsService->recordEvaluation($owner, [
                'skill_id' => $skillId,
                'workflow_id' => $wf->id,
                'workflow_step_id' => $step->id,
                'outcome' => $outcome,
                'quality_score' => $score,
                'notes' => $notes,
                'evidence' => $evidence,
            ]);
        }
    }

    private function decomposeObjective(string $objective, array $skills, array $decision, bool $hasProject): array
    {
        $lower = strtolower($objective);
        $skillSlugs = array_column($skills, 'slug');
        $modelKey = $decision['selected_model_key'] ?? 'gpt-6-sol';
        $isCreative = preg_match('/\b(image|video|poster|banner|slide|audio|brand|design|veo|nano banana|flow)\b/', $lower) === 1;
        $isCoding = $hasProject || preg_match('/\b(code|laravel|react|bug|refactor|test|endpoint|migration|ui|page|fix)\b/', $lower) === 1;
        $isResearch = preg_match('/\b(research|compare|audit|analyze|analysis|plan|report|summary|summarize)\b/', $lower) === 1;

        $steps = [[
            'step_key' => 'understand-and-brief',
            'title' => 'Understand objective & assemble context',
            'description' => 'Synthesize memory, constraints, and matched skills into an actionable plan.',
            'capability' => 'text_reasoning',
            'adapter_key' => 'hermes_text',
            'model_key' => $modelKey,
            'skill_slugs' => array_slice($skillSlugs, 0, 2),
            'depends_on' => [],
            'parallel_group' => null,
            'requires_workspace_write' => false,
            'requires_approval' => false,
        ]];

        $upstream = 'understand-and-brief';
        if ($isResearch) {
            $steps[] = [
                'step_key' => 'research-synthesis',
                'title' => 'Research & structured analysis',
                'description' => 'Produce verified findings and options as a reusable document artifact.',
                'capability' => 'text_reasoning',
                'adapter_key' => 'hermes_text',
                'model_key' => $modelKey,
                'skill_slugs' => array_slice($skillSlugs, 0, 2),
                'depends_on' => ['understand-and-brief'],
                'parallel_group' => 'branch-a',
                'requires_workspace_write' => false,
                'requires_approval' => false,
            ];
            $upstream = 'research-synthesis';
        }

        if ($isCreative) {
            $steps[] = [
                'step_key' => 'creative-asset-prep',
                'title' => 'Creative brief & media processing',
                'description' => 'Prepare structured storyboard/prompt specs or transform local media cleanly.',
                'capability' => 'creative_generation',
                'adapter_key' => 'local_media_tools',
                'model_key' => $modelKey,
                'skill_slugs' => array_values(array_intersect($skillSlugs, ['creative-studio', 'content-suite', 'frontend-craft'])) ?: array_slice($skillSlugs, 0, 1),
                'depends_on' => ['understand-and-brief'],
                'parallel_group' => $isResearch ? 'branch-b' : null,
                'requires_workspace_write' => false,
                'requires_approval' => false,
            ];
        }

        if ($isCoding) {
            $codingAdapter = ($decision['selected_agent'] ?? 'hermes') === 'antigravity_cli' ? 'antigravity_cli' : 'codex_exec_cli';
            $steps[] = [
                'step_key' => 'workspace-implementation',
                'title' => 'Implement workspace changes',
                'description' => 'Execute coding step under single-writer workspace lock after owner approval.',
                'capability' => 'native_coding_agent',
                'adapter_key' => $codingAdapter,
                'model_key' => $modelKey,
                'skill_slugs' => $skillSlugs,
                'depends_on' => [$upstream],
                'parallel_group' => null,
                'requires_workspace_write' => true,
                'requires_approval' => true,
            ];
        }

        $leafDeps = array_values(array_map(fn ($s) => $s['step_key'], array_slice($steps, 1))) ?: ['understand-and-brief'];
        $steps[] = [
            'step_key' => 'quality-gate-delivery',
            'title' => 'Verify quality gate & package artifacts',
            'description' => 'Confirm acceptance criteria and score evidence for continuous improvement.',
            'capability' => 'verification',
            'adapter_key' => 'hermes_text',
            'model_key' => $modelKey,
            'skill_slugs' => in_array('code-quality', $skillSlugs, true) ? ['code-quality'] : array_slice($skillSlugs, 0, 1),
            'depends_on' => $leafDeps,
            'parallel_group' => null,
            'requires_workspace_write' => false,
            'requires_approval' => false,
        ];

        return $steps;
    }

    private function validateDag(array $steps): array
    {
        if (! $steps || count($steps) > 16) {
            throw ValidationException::withMessages(['steps' => 'Workflow must contain between 1 and 16 steps.']);
        }

        $normalized = [];
        $seen = [];
        foreach ($steps as $index => $raw) {
            $key = Str::slug((string) ($raw['step_key'] ?? 'step-'.($index + 1)));
            if ($key === '' || isset($seen[$key])) {
                throw ValidationException::withMessages(['steps' => 'Each workflow step requires a unique step_key.']);
            }
            $seen[$key] = true;
            $normalized[] = [
                'step_key' => mb_substr($key, 0, 80),
                'title' => mb_substr(trim((string) ($raw['title'] ?? $key)), 0, 180),
                'description' => isset($raw['description']) ? mb_substr(trim((string) $raw['description']), 0, 1000) : null,
                'capability' => mb_substr((string) ($raw['capability'] ?? 'text_reasoning'), 0, 48),
                'adapter_key' => mb_substr((string) ($raw['adapter_key'] ?? 'hermes_text'), 0, 64),
                'model_key' => isset($raw['model_key']) ? mb_substr((string) $raw['model_key'], 0, 120) : null,
                'skill_slugs' => array_values(array_slice((array) ($raw['skill_slugs'] ?? []), 0, 5)),
                'depends_on' => array_values(array_unique(array_map(fn ($d) => Str::slug((string) $d), (array) ($raw['depends_on'] ?? [])))),
                'parallel_group' => isset($raw['parallel_group']) && $raw['parallel_group'] !== '' ? mb_substr((string) $raw['parallel_group'], 0, 48) : null,
                'requires_workspace_write' => (bool) ($raw['requires_workspace_write'] ?? false),
                'requires_approval' => (bool) ($raw['requires_approval'] ?? false),
            ];
        }

        $adj = [];
        foreach ($normalized as $step) {
            foreach ($step['depends_on'] as $dep) {
                if (! isset($seen[$dep]) || $dep === $step['step_key']) {
                    throw ValidationException::withMessages(['steps' => "Invalid dependency '{$dep}' on step '{$step['step_key']}'."]);
                }
            }
            $adj[$step['step_key']] = $step['depends_on'];
        }

        // Kahn topological cycle check
        $visiting = [];
        $visited = [];
        $dfs = function (string $node) use (&$dfs, &$adj, &$visiting, &$visited): void {
            if (isset($visited[$node])) {
                return;
            }
            if (isset($visiting[$node])) {
                throw ValidationException::withMessages(['steps' => 'Workflow dependency cycle detected.']);
            }
            $visiting[$node] = true;
            foreach ($adj[$node] as $dep) {
                $dfs($dep);
            }
            unset($visiting[$node]);
            $visited[$node] = true;
        };
        foreach (array_keys($adj) as $node) {
            $dfs($node);
        }

        return $normalized;
    }

    private function serializeWorkflow(object $wf, array $steps): array
    {
        return [
            'id' => $wf->id,
            'conversation_id' => $wf->conversation_id,
            'project_id' => $wf->project_id,
            'title' => $wf->title,
            'objective' => $wf->objective,
            'status' => $wf->status,
            'mode' => property_exists($wf, 'mode') ? ($wf->mode ?? 'ai_assisted') : 'ai_assisted',
            'planner_agent' => $wf->planner_agent,
            'budget' => json_decode($wf->budget_json ?? '{}', true) ?: [],
            'workspace_lock_key' => $wf->workspace_lock_key,
            'summary' => $wf->summary,
            'assembled_result' => property_exists($wf, 'assembled_result') ? $wf->assembled_result : null,
            'evaluation' => json_decode($wf->evaluation_json ?? '{}', true) ?: [],
            'created_at' => $wf->created_at,
            'updated_at' => $wf->updated_at,
            'steps' => array_map(fn ($step) => [
                'id' => $step->id,
                'position' => (int) $step->position,
                'step_key' => $step->step_key,
                'title' => $step->title,
                'description' => $step->description,
                'capability' => $step->capability,
                'adapter_key' => $step->adapter_key,
                'model_key' => $step->model_key,
                'skill_slugs' => json_decode($step->skill_slugs_json ?? '[]', true) ?: [],
                'depends_on' => json_decode($step->depends_on_json ?? '[]', true) ?: [],
                'parallel_group' => $step->parallel_group,
                'requires_workspace_write' => (bool) $step->requires_workspace_write,
                'requires_approval' => (bool) $step->requires_approval,
                'status' => $step->status,
                'attempt_count' => property_exists($step, 'attempt_count') ? (int) $step->attempt_count : 0,
                'failure_class' => property_exists($step, 'failure_class') ? $step->failure_class : null,
                'task_id' => $step->task_id,
                'input_artifact_ids' => json_decode($step->input_artifact_ids_json ?? '[]', true) ?: [],
                'output_artifact_ids' => json_decode($step->output_artifact_ids_json ?? '[]', true) ?: [],
                'result_summary' => $step->result_summary,
                'evidence' => json_decode($step->evidence_json ?? '{}', true) ?: [],
                'started_at' => $step->started_at,
                'completed_at' => $step->completed_at,
            ], $steps),
        ];
    }
}
