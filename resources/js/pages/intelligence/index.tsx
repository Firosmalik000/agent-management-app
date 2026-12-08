import { router, useForm } from '@inertiajs/react';
import { BookOpen, Download, Eye, FileCode2, Pin, Plus, RefreshCw, Sparkles, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { SummaryCard } from '@/components/summary-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';

interface MemoryRow {
    id: string;
    project_id: string | null;
    scope: string;
    kind: string;
    title: string;
    content: string;
    tags: string[];
    confidence: number;
    pinned: boolean;
    updated_at: string;
}

interface SkillRow {
    id: string;
    slug: string;
    name: string;
    description: string | null;
    source_ecosystem: string;
    category: string;
    enabled: boolean;
    usage_count: number;
    success_count: number;
    avg_quality_score: number | null;
}

interface EvaluationRow {
    id: string;
    skill_slug: string | null;
    outcome: string;
    quality_score: number;
    notes: string | null;
    created_at: string;
}

interface ArtifactRow {
    id: string;
    name: string;
    mime: string;
    bytes: number;
    artifact_type: string;
    visibility: string;
    previewable: boolean;
    provenance: {
        agent?: string;
        model?: string | null;
        skills?: string[];
    };
    created_at: string;
}

interface ProjectOption {
    id: string;
    name: string;
}

interface ImprovementProposalRow {
    id: string;
    target_type: string;
    target_ref: string | null;
    title: string;
    rationale: string;
    policy_version: number;
    status: string;
}

export default function IntelligenceIndex({
    memories,
    skills,
    evaluations,
    proposals = [],
    artifacts,
    projects,
    initialTab = 'memories',
    migrationPending,
}: {
    memories: MemoryRow[];
    skills: SkillRow[];
    evaluations: EvaluationRow[];
    proposals?: ImprovementProposalRow[];
    artifacts: ArtifactRow[];
    projects: ProjectOption[];
    initialTab?: 'memories' | 'skills' | 'artifacts' | 'evidence';
    migrationPending: boolean;
}) {
    const mappedTab = initialTab === 'evidence' ? 'skills' : initialTab;
    const [tab, setTab] = useState<'memories' | 'skills' | 'artifacts'>(mappedTab);
    useEffect(() => {
        setTab(mappedTab);
    }, [mappedTab]);
    const [memorySheet, setMemorySheet] = useState(false);
    const [artifactSheet, setArtifactSheet] = useState(false);
    const [previewArtifact, setPreviewArtifact] = useState<ArtifactRow | null>(null);
    const [syncMessage, setSyncMessage] = useState<string | null>(null);
    const [syncing, setSyncing] = useState(false);

    const memoryForm = useForm({
        title: '',
        content: '',
        scope: 'global',
        kind: 'fact',
        project_id: '',
        pinned: true,
    });

    const artifactForm = useForm({
        name: 'brief.md',
        artifact_type: 'markdown',
        content: '',
        project_id: '',
        visibility: 'synced',
    });

    function saveMemory(event: FormEvent) {
        event.preventDefault();
        memoryForm.post('/memories', {
            preserveScroll: true,
            onSuccess: () => {
                memoryForm.reset('title', 'content');
                setMemorySheet(false);
            },
        });
    }

    function saveArtifact(event: FormEvent) {
        event.preventDefault();
        artifactForm.post('/artifacts', {
            preserveScroll: true,
            onSuccess: () => {
                artifactForm.reset('content');
                setArtifactSheet(false);
            },
        });
    }

    async function syncLocalSkills() {
        setSyncing(true);
        setSyncMessage(null);
        try {
            const response = await fetch('http://127.0.0.1:47321/v1/skills/discover');
            if (!response.ok) {
                setSyncMessage(`Companion returned status ${response.status}.`);
                return;
            }
            const payload = await response.json();
            router.post('/skills/sync', { skills: payload.skills ?? [] }, {
                preserveScroll: true,
                onSuccess: () => setSyncMessage(`Synced ${payload.count ?? 0} local skills.`),
            });
        } catch {
            setSyncMessage('Local companion not reachable at 127.0.0.1:47321.');
        } finally {
            setSyncing(false);
        }
    }

    return (
        <AppLayout title="Knowledge">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Knowledge & artifacts</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Scoped memories, local skill intelligence, evidence scores, and reusable deliverables.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={() => setMemorySheet(true)} disabled={migrationPending}>
                            <Plus className="size-3.5" /> Add memory
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => setArtifactSheet(true)} disabled={migrationPending}>
                            <FileCode2 className="size-3.5" /> New artifact
                        </Button>
                    </div>
                </div>

                {migrationPending && (
                    <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-xs text-amber-200">
                        Intelligence tables migration (<code className="font-mono">2026_12_08_210000</code>) is pending owner local approval.
                    </div>
                )}

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SummaryCard title="Memories" value={memories.length} description="Injected selectively within context cap" />
                    <SummaryCard title="Skills" value={skills.length} description="Read-only metadata across local ecosystems" />
                    <SummaryCard title="Artifacts" value={artifacts.length} description="Private previews & downloadable outputs" />
                </div>

                <div className="flex flex-wrap items-center gap-2 border-b pb-2 text-xs">
                    {(['memories', 'skills', 'artifacts'] as const).map((key) => (
                        <Button
                            key={key}
                            type="button"
                            size="xs"
                            variant={tab === key ? 'default' : 'ghost'}
                            onClick={() => setTab(key)}
                        >
                            {key === 'memories' && <BookOpen className="size-3.5" />}
                            {key === 'skills' && <Sparkles className="size-3.5" />}
                            {key === 'artifacts' && <FileCode2 className="size-3.5" />}
                            {key === 'memories' ? 'Memories' : key === 'skills' ? 'Skills & Evidence' : 'Artifacts'}
                        </Button>
                    ))}
                </div>

                {tab === 'memories' && (
                    <div className="resource-list">
                        {memories.length === 0 ? (
                            <div className="px-4 py-8 text-center text-sm text-muted-foreground">
                                No memories saved yet. Pin rules, decisions, or project lessons so future tasks stay consistent.
                            </div>
                        ) : (
                            memories.map((mem) => (
                                <div key={mem.id} className="resource-row">
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm font-medium">{mem.title}</span>
                                            <Badge variant="outline">{mem.scope}</Badge>
                                            <Badge variant="secondary">{mem.kind}</Badge>
                                            {mem.pinned && <Badge>pinned</Badge>}
                                        </div>
                                        <p className="text-xs text-muted-foreground">{mem.content}</p>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="xs"
                                            variant="ghost"
                                            onClick={() => router.post(`/memories/${mem.id}/pin`, {}, { preserveScroll: true })}
                                        >
                                            <Pin className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="xs"
                                            variant="ghost"
                                            onClick={() => router.delete(`/memories/${mem.id}`, { preserveScroll: true })}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                )}

                {tab === 'skills' && (
                    <div className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="text-xs text-muted-foreground">
                                Discovers existing Codex and Antigravity <code className="font-mono">SKILL.md</code> files via local companion.
                            </span>
                            <Button type="button" size="xs" variant="outline" onClick={syncLocalSkills} disabled={syncing || migrationPending}>
                                <RefreshCw className="size-3.5" /> {syncing ? 'Syncing…' : 'Sync local skills'}
                            </Button>
                        </div>
                        {syncMessage && <p className="text-xs text-muted-foreground">{syncMessage}</p>}

                        <div className="resource-list">
                            {skills.length === 0 ? (
                                <div className="px-4 py-8 text-center text-sm text-muted-foreground">
                                    No skills registered yet. Click &ldquo;Sync local skills&rdquo; with your companion running.
                                </div>
                            ) : (
                                skills.map((skill) => (
                                    <div key={skill.id} className="resource-row">
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-sm font-medium">{skill.name}</span>
                                                <Badge variant="outline">{skill.source_ecosystem}</Badge>
                                                <Badge variant="secondary">{skill.category}</Badge>
                                                {skill.usage_count > 0 && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {skill.success_count}/{skill.usage_count} passed
                                                        {skill.avg_quality_score !== null ? ` · ${skill.avg_quality_score}%` : ''}
                                                    </span>
                                                )}
                                            </div>
                                            {skill.description && (
                                                <p className="text-xs text-muted-foreground line-clamp-2">{skill.description}</p>
                                            )}
                                        </div>
                                        <Button
                                            type="button"
                                            size="xs"
                                            variant={skill.enabled ? 'default' : 'outline'}
                                            onClick={() => router.post(`/skills/${skill.id}/toggle`, {}, { preserveScroll: true })}
                                        >
                                            {skill.enabled ? 'Enabled' : 'Disabled'}
                                        </Button>
                                    </div>
                                ))
                            )}
                        </div>

                        {evaluations.length > 0 && (
                            <div className="space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                                        Recent quality evidence
                                    </h2>
                                    <Button
                                        type="button"
                                        size="xs"
                                        variant="outline"
                                        onClick={() => router.post('/improvements/propose', {}, { preserveScroll: true })}
                                    >
                                        Check evidence for proposals
                                    </Button>
                                </div>
                                <div className="resource-list">
                                    {evaluations.map((ev) => (
                                        <div key={ev.id} className="resource-row text-xs">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant={ev.outcome === 'passed' ? 'default' : 'destructive'}>{ev.outcome}</Badge>
                                                <span className="font-medium">{ev.skill_slug ?? 'workflow-step'}</span>
                                                <span className="text-muted-foreground">Score {ev.quality_score}/100</span>
                                                {ev.notes && <span className="text-muted-foreground">— {ev.notes}</span>}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        {proposals.length > 0 && (
                            <div className="space-y-2">
                                <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                                    Versioned policy proposals
                                </h2>
                                <div className="resource-list">
                                    {proposals.map((prop) => (
                                        <div key={prop.id} className="resource-row text-xs">
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium text-sm">{prop.title}</span>
                                                    <Badge variant="outline">v{prop.policy_version}</Badge>
                                                    <Badge variant={prop.status === 'applied' ? 'default' : 'secondary'}>{prop.status}</Badge>
                                                </div>
                                                <p className="text-muted-foreground">{prop.rationale}</p>
                                            </div>
                                            {prop.status === 'pending_approval' && (
                                                <div className="flex items-center gap-1.5">
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        onClick={() => router.post(`/improvements/${prop.id}/decide`, { decision: 'approve' }, { preserveScroll: true })}
                                                    >
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        variant="ghost"
                                                        onClick={() => router.post(`/improvements/${prop.id}/decide`, { decision: 'reject' }, { preserveScroll: true })}
                                                    >
                                                        Reject
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {tab === 'artifacts' && (
                    <div className="resource-list">
                        {artifacts.length === 0 ? (
                            <div className="px-4 py-8 text-center text-sm text-muted-foreground">
                                No artifacts stored yet. Artifacts from conversations and workflow steps appear here.
                            </div>
                        ) : (
                            artifacts.map((art) => (
                                <div key={art.id} className="resource-row">
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm font-medium">{art.name}</span>
                                            <Badge variant="outline">{art.artifact_type}</Badge>
                                            <Badge variant="secondary">{art.visibility}</Badge>
                                            <span className="text-xs text-muted-foreground">{Math.max(1, Math.round(art.bytes / 1024))} KB</span>
                                        </div>
                                        {art.provenance?.agent && (
                                            <p className="text-xs text-muted-foreground">
                                                Producer: {art.provenance.agent}
                                                {art.provenance.model ? ` · ${art.provenance.model}` : ''}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {art.previewable && (
                                            <Button
                                                type="button"
                                                size="xs"
                                                variant="outline"
                                                onClick={() => setPreviewArtifact(art)}
                                            >
                                                <Eye className="size-3.5" /> Preview
                                            </Button>
                                        )}
                                        <a
                                            href={`/files/${art.id}/download`}
                                            className="inline-flex items-center gap-1 rounded-md border px-2 py-1 text-xs hover:bg-muted"
                                        >
                                            <Download className="size-3.5" /> Download
                                        </a>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                )}
            </section>

            <Sheet open={memorySheet} onOpenChange={setMemorySheet}>
                <SheetContent>
                    <SheetHeader>
                        <SheetTitle>Add memory</SheetTitle>
                        <SheetDescription>Persist a reusable rule, preference, fact, or lesson.</SheetDescription>
                    </SheetHeader>
                    <form onSubmit={saveMemory} className="mt-4 space-y-3 text-xs">
                        <FormField
                            id="mem-title"
                            label="Title"
                            required
                            maxLength={160}
                            value={memoryForm.data.title}
                            onChange={(e) => memoryForm.setData('title', e.target.value)}
                            error={memoryForm.errors.title}
                        />
                        <div className="grid grid-cols-2 gap-2">
                            <label className="text-muted-foreground">
                                Scope
                                <select
                                    className="workspace-select"
                                    value={memoryForm.data.scope}
                                    onChange={(e) => memoryForm.setData('scope', e.target.value)}
                                >
                                    <option value="global">Global</option>
                                    <option value="project">Project</option>
                                    <option value="workflow">Workflow</option>
                                </select>
                            </label>
                            <label className="text-muted-foreground">
                                Kind
                                <select
                                    className="workspace-select"
                                    value={memoryForm.data.kind}
                                    onChange={(e) => memoryForm.setData('kind', e.target.value)}
                                >
                                    <option value="fact">Fact</option>
                                    <option value="preference">Preference</option>
                                    <option value="decision">Decision</option>
                                    <option value="lesson">Lesson</option>
                                </select>
                            </label>
                        </div>
                        <label className="block text-muted-foreground">
                            Project (optional)
                            <select
                                className="workspace-select"
                                value={memoryForm.data.project_id}
                                onChange={(e) => memoryForm.setData('project_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {Array.isArray(projects) &&
                                    projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <label className="block text-muted-foreground">
                            Content
                            <textarea
                                className="mt-1 min-h-24 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                                required
                                maxLength={4000}
                                value={memoryForm.data.content}
                                onChange={(e) => memoryForm.setData('content', e.target.value)}
                            />
                        </label>
                        <label className="flex items-center gap-2 text-foreground">
                            <input
                                type="checkbox"
                                checked={memoryForm.data.pinned}
                                onChange={(e) => memoryForm.setData('pinned', e.target.checked)}
                            />
                            Pin for relevant contexts
                        </label>
                        <Button type="submit" size="sm" disabled={memoryForm.processing}>
                            Save memory
                        </Button>
                    </form>
                </SheetContent>
            </Sheet>

            <Sheet open={artifactSheet} onOpenChange={setArtifactSheet}>
                <SheetContent>
                    <SheetHeader>
                        <SheetTitle>Create artifact</SheetTitle>
                        <SheetDescription>Store a private text, markdown, code, or dataset deliverable.</SheetDescription>
                    </SheetHeader>
                    <form onSubmit={saveArtifact} className="mt-4 space-y-3 text-xs">
                        <FormField
                            id="art-name"
                            label="Filename"
                            required
                            maxLength={180}
                            value={artifactForm.data.name}
                            onChange={(e) => artifactForm.setData('name', e.target.value)}
                            error={artifactForm.errors.name}
                        />
                        <div className="grid grid-cols-2 gap-2">
                            <label className="text-muted-foreground">
                                Type
                                <select
                                    className="workspace-select"
                                    value={artifactForm.data.artifact_type}
                                    onChange={(e) => artifactForm.setData('artifact_type', e.target.value)}
                                >
                                    <option value="markdown">Markdown</option>
                                    <option value="text">Plain text</option>
                                    <option value="code">Code</option>
                                    <option value="document">Document</option>
                                    <option value="dataset">Dataset (JSON)</option>
                                </select>
                            </label>
                            <label className="text-muted-foreground">
                                Visibility
                                <select
                                    className="workspace-select"
                                    value={artifactForm.data.visibility}
                                    onChange={(e) => artifactForm.setData('visibility', e.target.value)}
                                >
                                    <option value="synced">Synced</option>
                                    <option value="local_only">Local only</option>
                                </select>
                            </label>
                        </div>
                        <label className="block text-muted-foreground">
                            Content
                            <textarea
                                className="mt-1 min-h-32 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                                required
                                value={artifactForm.data.content}
                                onChange={(e) => artifactForm.setData('content', e.target.value)}
                            />
                        </label>
                        <Button type="submit" size="sm" disabled={artifactForm.processing}>
                            Save artifact
                        </Button>
                    </form>
                </SheetContent>
            </Sheet>

            <Sheet open={previewArtifact !== null} onOpenChange={(open) => !open && setPreviewArtifact(null)}>
                <SheetContent className="sm:max-w-xl">
                    <SheetHeader>
                        <SheetTitle>{previewArtifact?.name ?? 'Artifact preview'}</SheetTitle>
                        <SheetDescription>
                            {previewArtifact?.mime} · {previewArtifact?.artifact_type} · {previewArtifact?.visibility}
                        </SheetDescription>
                    </SheetHeader>
                    {previewArtifact && (
                        <div className="mt-4 space-y-3">
                            {previewArtifact.mime.startsWith('image/') ? (
                                <img
                                    src={`/files/${previewArtifact.id}/preview`}
                                    alt={previewArtifact.name}
                                    className="max-h-96 w-full rounded-lg border object-contain"
                                />
                            ) : previewArtifact.mime.startsWith('video/') ? (
                                <video
                                    controls
                                    src={`/files/${previewArtifact.id}/preview`}
                                    className="max-h-96 w-full rounded-lg border"
                                />
                            ) : previewArtifact.mime.startsWith('audio/') ? (
                                <audio controls src={`/files/${previewArtifact.id}/preview`} className="w-full" />
                            ) : (
                                <iframe
                                    title={previewArtifact.name}
                                    src={`/files/${previewArtifact.id}/preview`}
                                    className="h-96 w-full rounded-lg border bg-background"
                                />
                            )}
                            <div className="flex justify-end">
                                <a
                                    href={`/files/${previewArtifact.id}/download`}
                                    className="inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-xs hover:bg-muted"
                                >
                                    <Download className="size-3.5" /> Download original
                                </a>
                            </div>
                        </div>
                    )}
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
