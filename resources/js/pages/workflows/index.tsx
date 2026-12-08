import { Link, router, useForm } from '@inertiajs/react';
import { Ban, CheckCircle2, FileText, GitBranch, Lock, Play, Plus, RotateCcw, SkipForward, Zap } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { SummaryCard } from '@/components/summary-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';

interface WorkflowStepRow {
    id: string;
    position: number;
    step_key: string;
    title: string;
    description: string | null;
    capability: string;
    adapter_key: string;
    model_key: string | null;
    skill_slugs: string[];
    depends_on: string[];
    parallel_group: string | null;
    requires_workspace_write: boolean;
    requires_approval: boolean;
    status: string;
    input_artifact_ids: string[];
    output_artifact_ids: string[];
    result_summary: string | null;
}

interface WorkflowRow {
    id: string;
    conversation_id: string | null;
    title: string;
    objective: string;
    status: string;
    mode?: string;
    planner_agent: string;
    workspace_lock_key: string | null;
    summary: string | null;
    assembled_result?: string | null;
    budget: {
        max_steps?: number;
        max_parallel?: number;
        max_model_calls?: number;
        spent_model_calls?: number;
    };
    steps: WorkflowStepRow[];
    created_at: string;
}

interface AdapterRow {
    key: string;
    label: string;
    category: string;
    surface: string;
    available: boolean;
    status: string;
    requires_approval: boolean;
    writes_workspace: boolean;
    notes: string;
}

interface ProjectOption {
    id: string;
    name: string;
}

interface SkillOption {
    id: string;
    slug: string;
    enabled: boolean;
}

interface ArtifactOption {
    id: string;
    name: string;
    workflow_id: string | null;
    artifact_type: string;
    previewable: boolean;
}

function statusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'succeeded' || status === 'ready') return 'default';
    if (status === 'failed' || status === 'blocked') return 'destructive';
    if (status === 'waiting_approval' || status === 'running') return 'outline';
    return 'secondary';
}

export default function WorkflowsIndex({
    workflows,
    adapters,
    projects,
    skills,
    artifacts,
    initialView = 'workflows',
    migrationPending,
}: {
    workflows: WorkflowRow[];
    adapters: AdapterRow[];
    projects: ProjectOption[];
    skills: SkillOption[];
    artifacts: ArtifactOption[];
    initialView?: 'workflows' | 'tasks' | 'approvals' | 'adapters';
    migrationPending: boolean;
}) {
    const [selectedStep, setSelectedStep] = useState<{ workflowId: string; step: WorkflowStepRow } | null>(null);
    const [artifactName, setArtifactName] = useState('step-output.md');
    const [artifactContent, setArtifactContent] = useState('');
    const [resultSummary, setResultSummary] = useState('');

    const planForm = useForm({
        objective: '',
        project_id: '',
        intelligence_mode: 'balanced',
    });

    function submitPlan(event: FormEvent) {
        event.preventDefault();
        planForm.post('/workflows', {
            preserveScroll: true,
            onSuccess: () => planForm.reset('objective'),
        });
    }

    function runVerticalSlice() {
        planForm.post('/workflows/vertical-slice', {
            preserveScroll: true,
            onSuccess: () => planForm.reset('objective'),
        });
    }

    function runTransition(workflowId: string, stepId: string, action: string, extra: Record<string, unknown> = {}) {
        router.post(
            `/workflows/${workflowId}/steps/${stepId}/transition`,
            { action, ...extra },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (action === 'complete') {
                        setSelectedStep(null);
                        setArtifactContent('');
                        setResultSummary('');
                    }
                },
            },
        );
    }

    const readyAdapters = adapters.filter((a) => a.available).length;
    const enabledSkills = skills.filter((s) => s.enabled).length;

    return (
        <AppLayout title="Workflows">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Workflows</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Decompose goals into dependency-aware steps across Hermes, native agents, and local tools.
                        </p>
                    </div>
                </div>

                {migrationPending && (
                    <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-xs text-amber-200">
                        Intelligence tables migration (<code className="font-mono">2026_12_08_210000</code>) is pending owner local approval.
                    </div>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SummaryCard title="Planned & active" value={workflows.length} description="Dependency-checked DAGs" />
                    <SummaryCard title="Ready adapters" value={`${readyAdapters} / ${adapters.length}`} description="Zero paid API fallback" />
                    <SummaryCard title="Active skills" value={enabledSkills} description="Matched per step objective" />
                </div>

                <form onSubmit={submitPlan} className="rounded-xl border bg-card p-4 space-y-3">
                    <FormField
                        id="workflow-objective"
                        label="New collaborative objective"
                        placeholder="e.g., Audit Laravel endpoints, prepare summary brief, and update React tests"
                        required
                        maxLength={4000}
                        value={planForm.data.objective}
                        onChange={(e) => planForm.setData('objective', e.target.value)}
                        error={planForm.errors.objective}
                    />
                    <div className="flex flex-wrap items-center gap-3">
                        <select
                            aria-label="Project scope"
                            className="workspace-select max-w-60"
                            value={planForm.data.project_id}
                            onChange={(e) => planForm.setData('project_id', e.target.value)}
                        >
                            <option value="">No project workspace</option>
                            {Array.isArray(projects) &&
                                projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                        </select>
                        <select
                            aria-label="Intelligence mode"
                            className="workspace-select max-w-44"
                            value={planForm.data.intelligence_mode}
                            onChange={(e) => planForm.setData('intelligence_mode', e.target.value)}
                        >
                            <option value="fast">Fast</option>
                            <option value="balanced">Balanced</option>
                            <option value="thorough">Thorough</option>
                        </select>
                        <Button type="submit" size="sm" disabled={planForm.processing || migrationPending}>
                            <Plus className="size-3.5" /> Plan workflow
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={planForm.processing || !planForm.data.objective.trim() || migrationPending}
                            onClick={runVerticalSlice}
                        >
                            <Zap className="size-3.5" /> Run local slice
                        </Button>
                    </div>
                </form>

                {initialView === 'approvals' && (
                    <div className="rounded-xl border bg-card p-4 space-y-2">
                        <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Pending owner approvals
                        </h2>
                        {workflows.flatMap((wf) =>
                            wf.steps
                                .filter((s) => s.status === 'waiting_approval')
                                .map((s) => (
                                    <div key={s.id} className="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-xs">
                                        <div>
                                            <span className="font-medium">{wf.title}</span> — {s.title}
                                        </div>
                                        <Button type="button" size="xs" onClick={() => runTransition(wf.id, s.id, 'approve')}>
                                            Approve step
                                        </Button>
                                    </div>
                                )),
                        ).length === 0 && (
                            <p className="text-xs text-muted-foreground">No workflow steps currently awaiting approval.</p>
                        )}
                    </div>
                )}

                <div className="space-y-4">
                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        Task graphs
                    </h2>
                    {workflows.length === 0 ? (
                        <div className="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            No workflows planned yet. Enter an objective above to generate a dependency-aware plan.
                        </div>
                    ) : (
                        workflows.map((wf) => {
                            const wfArtifacts = artifacts.filter((a) => a.workflow_id === wf.id);
                            return (
                                <div key={wf.id} className="rounded-xl border bg-card p-4 space-y-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <GitBranch className="size-4 text-muted-foreground" />
                                                <span className="font-medium text-sm">{wf.title}</span>
                                                <Badge variant={statusVariant(wf.status)}>{wf.status}</Badge>
                                                {wf.workspace_lock_key && (
                                                    <Badge variant="outline" className="gap-1">
                                                        <Lock className="size-3" /> Single-writer lock
                                                    </Badge>
                                                )}
                                            </div>
                                            {wf.summary && (
                                                <p className="mt-1 text-xs text-muted-foreground">{wf.summary}</p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            <span>Calls {wf.budget?.spent_model_calls ?? 0}/{wf.budget?.max_model_calls ?? 10}</span>
                                            {wf.conversation_id && (
                                                <Link href={`/chat/${wf.conversation_id}`} className="text-primary hover:underline">
                                                    Open chat result
                                                </Link>
                                            )}
                                            {wf.status !== 'succeeded' && wf.status !== 'cancelled' && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        variant="outline"
                                                        onClick={() => router.post(`/workflows/${wf.id}/run`, {}, { preserveScroll: true })}
                                                    >
                                                        <Play className="size-3" /> Auto-run
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        variant="ghost"
                                                        onClick={() => router.post(`/workflows/${wf.id}/cancel`, {}, { preserveScroll: true })}
                                                    >
                                                        <Ban className="size-3" /> Cancel
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <div className="divide-y rounded-lg border bg-background/50">
                                        {wf.steps.map((step) => (
                                            <div key={step.id} className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5 text-xs">
                                                <div className="min-w-0 flex-1 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium text-foreground">{step.title}</span>
                                                        <Badge variant={statusVariant(step.status)}>{step.status}</Badge>
                                                        <Badge variant="secondary">{step.adapter_key}</Badge>
                                                        {step.parallel_group && (
                                                            <Badge variant="outline">{step.parallel_group}</Badge>
                                                        )}
                                                        {step.requires_workspace_write && (
                                                            <Badge variant="outline">workspace write</Badge>
                                                        )}
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-3 text-muted-foreground">
                                                        {step.depends_on.length > 0 && (
                                                            <span>After: {step.depends_on.join(', ')}</span>
                                                        )}
                                                        {step.skill_slugs.length > 0 && (
                                                            <span>Skills: {step.skill_slugs.join(', ')}</span>
                                                        )}
                                                        {(step.input_artifact_ids.length > 0 || step.output_artifact_ids.length > 0) && (
                                                            <span>
                                                                Artifacts: {step.input_artifact_ids.length} in / {step.output_artifact_ids.length} out
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {step.status === 'waiting_approval' && (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            variant="outline"
                                                            onClick={() => runTransition(wf.id, step.id, 'approve')}
                                                        >
                                                            Approve
                                                        </Button>
                                                    )}
                                                    {step.status === 'ready' && (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            variant="outline"
                                                            onClick={() => runTransition(wf.id, step.id, 'start')}
                                                        >
                                                            <Play className="size-3" /> Start
                                                        </Button>
                                                    )}
                                                    {(step.status === 'ready' || step.status === 'running') && (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            onClick={() => {
                                                                setSelectedStep({ workflowId: wf.id, step });
                                                                setArtifactName(`${step.step_key}.md`);
                                                            }}
                                                        >
                                                            <CheckCircle2 className="size-3" /> Complete
                                                        </Button>
                                                    )}
                                                    {(step.status === 'pending' || step.status === 'ready' || step.status === 'waiting_approval') && (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            variant="ghost"
                                                            onClick={() => runTransition(wf.id, step.id, 'skip')}
                                                        >
                                                            <SkipForward className="size-3" /> Skip
                                                        </Button>
                                                    )}
                                                    {(step.status === 'failed' || step.status === 'blocked') && (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            variant="outline"
                                                            onClick={() => runTransition(wf.id, step.id, 'retry')}
                                                        >
                                                            <RotateCcw className="size-3" /> Retry
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {wfArtifacts.length > 0 && (
                                        <div className="flex flex-wrap items-center gap-2 pt-1 text-xs">
                                            <span className="text-muted-foreground">Deliverables:</span>
                                            {wfArtifacts.map((art) => (
                                                <a
                                                    key={art.id}
                                                    href={art.previewable ? `/files/${art.id}/preview` : `/files/${art.id}/download`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 hover:bg-muted"
                                                >
                                                    <FileText className="size-3" /> {art.name}
                                                </a>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            );
                        })
                    )}
                </div>

                <div className="space-y-2.5">
                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        Execution adapters
                    </h2>
                    <div className="resource-list">
                        {adapters.map((adapter) => (
                            <div key={adapter.key} className="resource-row">
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-medium">{adapter.label}</span>
                                        <Badge variant={adapter.available ? 'default' : 'secondary'}>{adapter.status}</Badge>
                                        <Badge variant="outline">{adapter.category}</Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">{adapter.notes}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <Sheet open={selectedStep !== null} onOpenChange={(open) => !open && setSelectedStep(null)}>
                <SheetContent>
                    <SheetHeader>
                        <SheetTitle>Complete workflow step</SheetTitle>
                        <SheetDescription>
                            {selectedStep?.step.title} — optionally attach a structured deliverable passed to downstream steps.
                        </SheetDescription>
                    </SheetHeader>
                    {selectedStep && (
                        <div className="mt-4 space-y-3 text-xs">
                            <FormField
                                id="step-summary"
                                label="Result summary"
                                placeholder="What was accomplished and verified"
                                value={resultSummary}
                                onChange={(e) => setResultSummary(e.target.value)}
                            />
                            <FormField
                                id="step-artifact-name"
                                label="Output artifact filename (optional)"
                                value={artifactName}
                                onChange={(e) => setArtifactName(e.target.value)}
                            />
                            <label className="block text-muted-foreground">
                                Output content (optional)
                                <textarea
                                    className="mt-1 min-h-28 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                                    placeholder="# Summary or structured output..."
                                    value={artifactContent}
                                    onChange={(e) => setArtifactContent(e.target.value)}
                                />
                            </label>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    runTransition(selectedStep.workflowId, selectedStep.step.id, 'complete', {
                                        result_summary: resultSummary || 'Completed cleanly.',
                                        artifact_name: artifactName,
                                        artifact_type: 'markdown',
                                        artifact_content: artifactContent || undefined,
                                        quality_score: 90,
                                    })
                                }
                            >
                                Save & complete step
                            </Button>
                        </div>
                    )}
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
