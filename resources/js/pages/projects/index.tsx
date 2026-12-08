import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    Code2,
    FileText,
    Folder,
    FolderOpen,
    GitBranch,
    MessageSquare,
    Palette,
    Plus,
    RefreshCw,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';
import type { DeviceStatus, PageSlice } from '@/types/conversations';

const COMPANION_URL = 'http://127.0.0.1:47321';

type ProjectType = 'general' | 'development' | 'creative';

interface WorkspaceSummary {
    name?: string;
    root?: string;
    technologies?: string[];
    instructions?: string[];
    skills?: string[];
    git?: {
        is_repo?: boolean;
        branch?: string | null;
        changed_count?: number;
        changed_files?: { status: string; path: string }[];
    };
}

interface Project {
    id: string;
    name: string;
    project_type: ProjectType;
    description: string | null;
    instructions: string | null;
    device_id: string | null;
    workspace_path: string | null;
    workspace_summary: WorkspaceSummary | null;
}

interface TreeEntry {
    name: string;
    path: string;
    type: 'dir' | 'file';
    size: number | null;
    restricted: boolean;
}

const typeMeta: Record<ProjectType, { label: string; icon: typeof Folder }> = {
    general: { label: 'General', icon: Folder },
    development: { label: 'Development', icon: Code2 },
    creative: { label: 'Creative', icon: Palette },
};

async function companionPost<T>(path: string, body: unknown, timeoutMs = 15000): Promise<T> {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const response = await fetch(`${COMPANION_URL}${path}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
            signal: controller.signal,
        });
        const data = (await response.json()) as T & { error?: string };
        if (!response.ok) {
            throw new Error(data.error || 'Companion request failed');
        }
        return data;
    } finally {
        clearTimeout(timer);
    }
}

function CreateProjectDialog({
    open,
    onOpenChange,
    devices,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    devices: DeviceStatus[];
}) {
    const form = useForm({
        name: '',
        project_type: 'general' as ProjectType,
        description: '',
        instructions: '',
        device_id: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/projects', {
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>New project</DialogTitle>
                    <DialogDescription>
                        Organize conversations, instructions, and optional local workspaces.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-3 text-xs">
                    <label className="block text-muted-foreground">
                        Name
                        <Input
                            className="mt-1"
                            required
                            maxLength={120}
                            placeholder="e.g. Personal AI OS"
                            value={form.data.name}
                            onChange={(event) => form.setData('name', event.target.value)}
                        />
                    </label>
                    <label className="block text-muted-foreground">
                        Project type
                        <select
                            className="workspace-select"
                            value={form.data.project_type}
                            onChange={(event) =>
                                form.setData('project_type', event.target.value as ProjectType)
                            }
                        >
                            <option value="general">General project</option>
                            <option value="development">Development project (code workspace)</option>
                            <option value="creative">Creative project</option>
                        </select>
                    </label>
                    {form.data.project_type === 'development' && (
                        <label className="block text-muted-foreground">
                            Authorized device
                            <select
                                className="workspace-select"
                                value={form.data.device_id}
                                onChange={(event) => form.setData('device_id', event.target.value)}
                            >
                                <option value="">Select later</option>
                                {devices
                                    .filter((device) => !device.revoked_at)
                                    .map((device) => (
                                        <option key={device.id} value={device.id}>
                                            {device.name}
                                        </option>
                                    ))}
                            </select>
                        </label>
                    )}
                    <label className="block text-muted-foreground">
                        Description
                        <Input
                            className="mt-1"
                            maxLength={1000}
                            placeholder="Short purpose (optional)"
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                        />
                    </label>
                    <label className="block text-muted-foreground">
                        Instructions
                        <textarea
                            className="mt-1 min-h-20 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                            maxLength={1000}
                            placeholder="Guidance included in new conversations for this project…"
                            value={form.data.instructions}
                            onChange={(event) => form.setData('instructions', event.target.value)}
                        />
                    </label>
                    {Object.values(form.errors).map((error) => (
                        <p key={error} role="alert" className="text-destructive">
                            {error}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button type="button" variant="ghost" size="sm" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" size="sm" disabled={form.processing || !form.data.name.trim()}>
                            Create project
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function WorkspaceExplorer({ project }: { project: Project }) {
    const [tab, setTab] = useState<'files' | 'git'>('files');
    const [cwd, setCwd] = useState('');
    const [entries, setEntries] = useState<TreeEntry[]>([]);
    const [summary, setSummary] = useState<WorkspaceSummary | null>(project.workspace_summary);
    const [preview, setPreview] = useState<{ path: string; content: string; truncated: boolean } | null>(null);
    const [diff, setDiff] = useState<{ diff: string; truncated: boolean } | null>(null);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);

    async function loadDirectory(path = '') {
        setLoading(true);
        setError('');
        setPreview(null);
        try {
            const [inspected, tree] = await Promise.all([
                companionPost<WorkspaceSummary>('/v1/workspace/inspect', { project_id: project.id }),
                companionPost<{ path: string; entries: TreeEntry[] }>('/v1/workspace/tree', {
                    project_id: project.id,
                    path,
                }),
            ]);
            setSummary(inspected);
            setCwd(tree.path);
            setEntries(tree.entries);
        } catch (err) {
            setError(
                err instanceof Error
                    ? err.message
                    : 'Connect and authorize this folder on your local companion first.',
            );
        } finally {
            setLoading(false);
        }
    }

    async function openFile(path: string) {
        setLoading(true);
        setError('');
        try {
            const data = await companionPost<{ path: string; content: string; truncated: boolean }>(
                '/v1/workspace/read',
                { project_id: project.id, path },
            );
            setPreview(data);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to read file.');
        } finally {
            setLoading(false);
        }
    }

    async function loadDiff() {
        setLoading(true);
        setError('');
        try {
            const data = await companionPost<{ diff: string; truncated: boolean }>('/v1/workspace/diff', {
                project_id: project.id,
            });
            setDiff(data);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to read git diff.');
        } finally {
            setLoading(false);
        }
    }

    const parentPath = cwd.includes('/') ? cwd.slice(0, cwd.lastIndexOf('/')) : '';

    useEffect(() => {
        if (project.workspace_path) {
            void loadDirectory('');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [project.id, project.workspace_path]);

    return (
        <div className="space-y-4 text-xs">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-1.5">
                    <Button
                        size="xs"
                        variant={tab === 'files' ? 'default' : 'ghost'}
                        onClick={() => setTab('files')}
                    >
                        Files
                    </Button>
                    <Button
                        size="xs"
                        variant={tab === 'git' ? 'default' : 'ghost'}
                        onClick={() => {
                            setTab('git');
                            void loadDiff();
                        }}
                    >
                        Git changes
                    </Button>
                </div>
                <Button
                    size="xs"
                    variant="outline"
                    disabled={loading}
                    onClick={() => void loadDirectory(cwd)}
                >
                    <RefreshCw className="size-3" />
                    Inspect local
                </Button>
            </div>

            {summary && (
                <div className="space-y-2 rounded-xl border bg-muted/40 p-3">
                    <div className="flex flex-wrap gap-1.5">
                        {summary.git?.is_repo && (
                            <Badge variant="secondary">
                                <GitBranch className="size-3" />
                                {summary.git.branch || 'git'} ({summary.git.changed_count ?? 0} changed)
                            </Badge>
                        )}
                        {summary.technologies?.map((tech) => (
                            <Badge key={tech} variant="outline">
                                {tech}
                            </Badge>
                        ))}
                        {summary.instructions?.map((doc) => (
                            <Badge key={doc} variant="outline">
                                {doc}
                            </Badge>
                        ))}
                    </div>
                    {!!summary.skills?.length && (
                        <p className="text-muted-foreground">
                            Discovered skills: {summary.skills.slice(0, 6).join(', ')}
                            {summary.skills.length > 6 ? ` +${summary.skills.length - 6}` : ''}
                        </p>
                    )}
                </div>
            )}

            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}

            {tab === 'files' && (
                <div className="space-y-2">
                    {cwd && (
                        <button
                            type="button"
                            onClick={() => void loadDirectory(parentPath)}
                            className="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-3" />
                            Up from /{cwd}
                        </button>
                    )}
                    {preview ? (
                        <div className="space-y-2">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate font-medium">{preview.path}</span>
                                <Button size="xs" variant="ghost" onClick={() => setPreview(null)}>
                                    Close preview
                                </Button>
                            </div>
                            <pre className="max-h-72 overflow-auto rounded-lg border bg-muted p-3 text-[11px] leading-relaxed">
                                {preview.content}
                            </pre>
                            {preview.truncated && (
                                <p className="text-muted-foreground">Preview truncated at 64 KiB.</p>
                            )}
                        </div>
                    ) : entries.length ? (
                        <ul className="divide-y rounded-lg border">
                            {entries.map((entry) => (
                                <li key={entry.path}>
                                    <button
                                        type="button"
                                        disabled={entry.restricted || loading}
                                        onClick={() =>
                                            entry.type === 'dir'
                                                ? void loadDirectory(entry.path)
                                                : void openFile(entry.path)
                                        }
                                        className="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-muted disabled:opacity-50"
                                    >
                                        {entry.type === 'dir' ? (
                                            <Folder className="size-3.5 shrink-0 text-primary" />
                                        ) : (
                                            <FileText className="size-3.5 shrink-0 text-muted-foreground" />
                                        )}
                                        <span className="min-w-0 flex-1 truncate">{entry.name}</span>
                                        {entry.restricted && (
                                            <span className="text-[10px] text-muted-foreground">Protected</span>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="py-4 text-center text-muted-foreground">
                            Click Inspect local to browse authorized workspace files read-only.
                        </p>
                    )}
                </div>
            )}

            {tab === 'git' && (
                <div className="space-y-3">
                    {summary?.git?.changed_files?.length ? (
                        <ul className="space-y-1 rounded-lg border p-2.5">
                            {summary.git.changed_files.map((item) => (
                                <li key={item.path} className="flex items-center gap-2">
                                    <Badge variant="outline" className="w-8 justify-center">
                                        {item.status}
                                    </Badge>
                                    <span className="truncate">{item.path}</span>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                    <pre className="max-h-72 overflow-auto rounded-lg border bg-muted p-3 text-[11px] leading-relaxed">
                        {diff?.diff || 'No uncommitted diff loaded.'}
                    </pre>
                </div>
            )}
        </div>
    );
}

function ProjectDetailSheet({
    project,
    devices,
    onClose,
}: {
    project: Project | null;
    devices: DeviceStatus[];
    onClose: () => void;
}) {
    const [tab, setTab] = useState<'settings' | 'explorer'>(
        project?.project_type === 'development' && project?.workspace_path ? 'explorer' : 'settings',
    );
    const [pickerError, setPickerError] = useState('');
    const [picking, setPicking] = useState(false);

    const form = useForm({
        name: project?.name ?? '',
        project_type: project?.project_type ?? 'general',
        description: project?.description ?? '',
        instructions: project?.instructions ?? '',
        device_id: project?.device_id ?? '',
        workspace_path: project?.workspace_path ?? '',
        workspace_summary: project?.workspace_summary ?? null,
    });

    if (!project) return null;

    async function pickFolder() {
        if (!project) return;
        setPicking(true);
        setPickerError('');
        try {
            const result = await companionPost<{
                cancelled: boolean;
                path: string | null;
                summary?: WorkspaceSummary;
            }>(
                '/v1/workspace/pick',
                {
                    project_id: project.id,
                    initial_dir: form.data.workspace_path || undefined,
                },
                120000,
            );
            if (!result.cancelled && result.path) {
                form.setData((prev) => ({
                    ...prev,
                    workspace_path: result.path ?? '',
                    workspace_summary: result.summary ?? prev.workspace_summary,
                }));
            }
        } catch (err) {
            setPickerError(
                err instanceof Error
                    ? err.message
                    : 'Local companion must be running to pick a directory.',
            );
        } finally {
            setPicking(false);
        }
    }

    return (
        <Sheet open={true} onOpenChange={(open) => !open && onClose()}>
            <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>{project.name}</SheetTitle>
                    <SheetDescription>
                        {typeMeta[project.project_type].label} project
                    </SheetDescription>
                </SheetHeader>

                <div className="space-y-5 px-5 pb-6">
                    {project.project_type === 'development' && (
                        <div className="flex items-center gap-2 border-b pb-3">
                            <Button
                                size="xs"
                                variant={tab === 'settings' ? 'default' : 'ghost'}
                                onClick={() => setTab('settings')}
                            >
                                Settings & folder
                            </Button>
                            <Button
                                size="xs"
                                variant={tab === 'explorer' ? 'default' : 'ghost'}
                                onClick={() => setTab('explorer')}
                            >
                                Workspace explorer
                            </Button>
                        </div>
                    )}

                    {tab === 'explorer' && project.project_type === 'development' ? (
                        <WorkspaceExplorer project={project} />
                    ) : (
                        <form
                            className="space-y-3 text-xs"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.patch(`/projects/${project.id}`, {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <label className="block text-muted-foreground">
                                Name
                                <Input
                                    className="mt-1"
                                    required
                                    maxLength={120}
                                    value={form.data.name}
                                    onChange={(event) => form.setData('name', event.target.value)}
                                />
                            </label>
                            <label className="block text-muted-foreground">
                                Project type
                                <select
                                    className="workspace-select"
                                    value={form.data.project_type}
                                    onChange={(event) =>
                                        form.setData('project_type', event.target.value as ProjectType)
                                    }
                                >
                                    <option value="general">General project</option>
                                    <option value="development">Development project</option>
                                    <option value="creative">Creative project</option>
                                </select>
                            </label>
                            {form.data.project_type === 'development' && (
                                <>
                                    <label className="block text-muted-foreground">
                                        Authorized device
                                        <select
                                            className="workspace-select"
                                            value={form.data.device_id}
                                            onChange={(event) =>
                                                form.setData('device_id', event.target.value)
                                            }
                                        >
                                            <option value="">Select device</option>
                                            {devices
                                                .filter((device) => !device.revoked_at)
                                                .map((device) => (
                                                    <option key={device.id} value={device.id}>
                                                        {device.name}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                    <div className="space-y-1.5">
                                        <span className="block text-muted-foreground">
                                            Local workspace directory
                                        </span>
                                        <div className="flex items-center gap-2">
                                            <Input
                                                readOnly
                                                value={form.data.workspace_path}
                                                placeholder="No folder selected"
                                                className="flex-1"
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={picking}
                                                onClick={() => void pickFolder()}
                                            >
                                                <FolderOpen className="size-3.5" />
                                                {picking ? 'Choosing…' : 'Browse directory'}
                                            </Button>
                                        </div>
                                        {pickerError && (
                                            <p role="alert" className="text-destructive">
                                                {pickerError}
                                            </p>
                                        )}
                                    </div>
                                </>
                            )}
                            <label className="block text-muted-foreground">
                                Description
                                <Input
                                    className="mt-1"
                                    maxLength={1000}
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData('description', event.target.value)
                                    }
                                />
                            </label>
                            <label className="block text-muted-foreground">
                                Project instructions
                                <textarea
                                    className="mt-1 min-h-24 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                                    maxLength={1000}
                                    value={form.data.instructions}
                                    onChange={(event) =>
                                        form.setData('instructions', event.target.value)
                                    }
                                />
                            </label>
                            {Object.values(form.errors).map((error) => (
                                <p key={error} role="alert" className="text-destructive">
                                    {error}
                                </p>
                            ))}
                            <div className="flex items-center justify-between pt-2">
                                <Link
                                    href={`/chat?project_id=${project.id}`}
                                    className={buttonVariants({ variant: 'outline', size: 'sm' })}
                                >
                                    <MessageSquare className="size-3.5" />
                                    Open chats
                                </Link>
                                <Button size="sm" disabled={form.processing}>
                                    {form.processing ? 'Saving…' : 'Save project'}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

export default function Projects({
    projects,
    devices = [],
    workspaceSchemaReady = true,
    selectedProjectId = null,
}: {
    projects: PageSlice<Project>;
    devices?: DeviceStatus[];
    workspaceSchemaReady?: boolean;
    selectedProjectId?: string | null;
}) {
    const [createOpen, setCreateOpen] = useState(false);
    const [selectedId, setSelectedId] = useState<string | null>(selectedProjectId);
    const [openingFolder, setOpeningFolder] = useState(false);
    const [openError, setOpenError] = useState('');
    const selected = projects.data.find((project) => project.id === selectedId) ?? null;

    async function openLocalFolder() {
        setOpeningFolder(true);
        setOpenError('');
        const newId = crypto.randomUUID();
        const activeDevice =
            devices.find((d) => !d.revoked_at && d.availability === 'recent_heartbeat') ??
            devices.find((d) => !d.revoked_at);
        try {
            const picked = await companionPost<{
                cancelled: boolean;
                path: string | null;
                summary?: WorkspaceSummary;
            }>('/v1/workspace/pick', { project_id: newId }, 120000);
            if (picked.cancelled || !picked.path) return;
            const folderName = picked.summary?.name || picked.path.split('/').filter(Boolean).pop() || 'Workspace';
            router.post(
                '/projects',
                {
                    id: newId,
                    name: folderName.slice(0, 120),
                    project_type: 'development',
                    device_id: activeDevice?.id ?? null,
                    workspace_path: picked.path,
                    workspace_summary: (picked.summary ?? null) as unknown as null,
                    open_workspace: true,
                },
                {
                    onSuccess: () => setSelectedId(newId),
                },
            );
        } catch (err) {
            setOpenError(
                err instanceof Error
                    ? err.message
                    : 'Local companion must be running on Devices to open a local folder.',
            );
        } finally {
            setOpeningFolder(false);
        }
    }

    return (
        <AppLayout title="Projects">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Projects</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Open a local repository or organize conversations with shared instructions.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={openingFolder}
                            onClick={() => void openLocalFolder()}
                        >
                            <FolderOpen className="size-4" />
                            {openingFolder ? 'Selecting folder…' : 'Open local folder'}
                        </Button>
                        <Button size="sm" onClick={() => setCreateOpen(true)}>
                            <Plus className="size-4" />
                            New project
                        </Button>
                    </div>
                </div>
                {openError && (
                    <p role="alert" className="text-xs text-destructive">
                        {openError}
                    </p>
                )}

                {!workspaceSchemaReady && (
                    <p role="status" className="rounded-lg border bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        Device-linked workspace fields are awaiting local database migration approval.
                    </p>
                )}

                {!projects.data.length ? (
                    <div className="py-12 text-center">
                        <Sparkles className="mx-auto mb-3 size-7 text-muted-foreground" />
                        <p className="text-base font-medium">No projects yet</p>
                        <p className="mx-auto mt-1.5 max-w-md text-xs text-muted-foreground">
                            Create a general, development, or creative project to organize your work.
                        </p>
                    </div>
                ) : (
                    <div className="resource-list">
                        {projects.data.map((project) => {
                            const meta = typeMeta[project.project_type] ?? typeMeta.general;
                            const Icon = meta.icon;
                            return (
                                <article key={project.id} className="resource-row">
                                    <Icon className="size-4 shrink-0 text-muted-foreground" />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2 className="font-medium">{project.name}</h2>
                                            <Badge variant="outline">{meta.label}</Badge>
                                            {project.workspace_summary?.git?.branch && (
                                                <Badge variant="secondary">
                                                    <GitBranch className="size-3" />
                                                    {project.workspace_summary.git.branch}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 truncate text-xs text-muted-foreground">
                                            {project.workspace_path ||
                                                project.description ||
                                                'No description'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Link
                                            href={`/chat?project_id=${project.id}`}
                                            className={buttonVariants({ variant: 'ghost', size: 'sm' })}
                                        >
                                            Chats
                                        </Link>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => setSelectedId(project.id)}
                                        >
                                            Manage
                                            <ChevronRight className="size-3.5" />
                                        </Button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                )}

                {(projects.prev_page_url || projects.next_page_url) && (
                    <div className="flex gap-4 text-xs">
                        {projects.prev_page_url && (
                            <Link href={projects.prev_page_url} className="hover:underline">
                                Previous
                            </Link>
                        )}
                        {projects.next_page_url && (
                            <Link href={projects.next_page_url} className="hover:underline">
                                Next
                            </Link>
                        )}
                    </div>
                )}
            </section>

            <CreateProjectDialog
                open={createOpen}
                onOpenChange={setCreateOpen}
                devices={devices}
            />
            {selected && (
                <ProjectDetailSheet
                    key={selected.id}
                    project={selected}
                    devices={devices}
                    onClose={() => setSelectedId(null)}
                />
            )}
        </AppLayout>
    );
}
