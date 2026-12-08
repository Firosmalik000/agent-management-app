import { Link, router, useForm, usePoll } from '@inertiajs/react';
import {
    Activity,
    Archive,
    ArchiveRestore,
    ArrowUp,
    Circle,
    Copy,
    Folder,
    HelpCircle,
    MoreHorizontal,
    Orbit,
    Paperclip,
    Pencil,
    RefreshCw,
} from 'lucide-react';
import { useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { MessageContent, copyText } from '@/components/chat/message-content';
import { ModelSelector } from '@/components/chat/model-selector';
import {
    ConversationFiles,
    ExecutionSettingsPopover,
    WorkspaceHelpDialog,
} from '@/components/chat/workspace-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import type { ChatWorkspaceProps, Conversation, Message } from '@/types/conversations';

type Panel = 'files' | 'activity' | null;

const stateLabels: Record<Message['status'], string> = {
    pending: 'Queued for device',
    claimed: 'Preparing',
    running: 'Working',
    succeeded: 'Completed',
    failed: 'Failed',
    interrupted: 'Interrupted',
    unknown: 'Outcome unknown',
    cancelled: 'Cancelled',
};

const stateHints: Record<Message['status'], string> = {
    pending: 'Waiting for a paired local device to claim this task.',
    claimed: 'Your device claimed this task and is preparing execution.',
    running: 'Your device is actively running this task.',
    succeeded: 'Completed cleanly.',
    failed: 'Execution stopped with an error. Inspect activity for details.',
    interrupted: 'Cancellation was acknowledged and settled.',
    unknown: 'Connection dropped before confirmation. Reconnect the original device to reconcile; do not resubmit.',
    cancelled: 'Cancelled before execution began.',
};

function ConversationActions({
    conversation,
    projects,
    onOpenPanel,
}: {
    conversation: Conversation;
    projects: ChatWorkspaceProps['projects'];
    onOpenPanel: (panel: Panel) => void;
}) {
    const [dialog, setDialog] = useState<'rename' | 'project' | null>(null);
    const rename = useForm({ title: conversation.title });
    const assign = useForm({ project_id: conversation.project_id ?? '' });

    function toggleArchive() {
        router.patch(
            `/chat/${conversation.id}`,
            { archived: !conversation.archived_at },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            aria-label="Conversation actions"
                        />
                    }
                >
                    <MoreHorizontal className="size-4" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => setDialog('rename')}>
                        <Pencil />
                        Rename
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => setDialog('project')}>
                        <Folder />
                        {conversation.project_id ? 'Change project' : 'Add to project'}
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onClick={() => onOpenPanel('files')}>
                        <Paperclip />
                        Files & artifacts
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => onOpenPanel('activity')}>
                        <Activity />
                        Execution activity
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onClick={toggleArchive}>
                        {conversation.archived_at ? <ArchiveRestore /> : <Archive />}
                        {conversation.archived_at ? 'Restore' : 'Archive'}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={dialog === 'rename'} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Rename conversation</DialogTitle>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (!rename.data.title.trim()) return;
                            rename.patch(`/chat/${conversation.id}`, {
                                preserveScroll: true,
                                onSuccess: () => setDialog(null),
                            });
                        }}
                    >
                        <Input
                            autoFocus
                            aria-label="Conversation title"
                            maxLength={120}
                            value={rename.data.title}
                            onChange={(event) => rename.setData('title', event.target.value)}
                        />
                        {rename.errors.title && (
                            <p role="alert" className="text-xs text-destructive">
                                {rename.errors.title}
                            </p>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="ghost" size="sm" onClick={() => setDialog(null)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={rename.processing || !rename.data.title.trim()}
                            >
                                Save
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'project'} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Project assignment</DialogTitle>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            assign.patch(`/chat/${conversation.id}`, {
                                preserveScroll: true,
                                onSuccess: () => setDialog(null),
                            });
                        }}
                    >
                        <label className="block text-xs text-muted-foreground">
                            Project
                            <select
                                aria-label="Project"
                                className="workspace-select"
                                value={assign.data.project_id}
                                onChange={(event) => assign.setData('project_id', event.target.value)}
                            >
                                <option value="">No project</option>
                                {projects.map((project) => (
                                    <option key={project.id} value={project.id}>
                                        {project.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {assign.errors.project_id && (
                            <p role="alert" className="text-xs text-destructive">
                                {assign.errors.project_id}
                            </p>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="ghost" size="sm" onClick={() => setDialog(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" size="sm" disabled={assign.processing}>
                                Save
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Composer({
    conversation,
    submissionKey,
    blocked,
    limits,
    onOpenFiles,
    models,
    combos = [],
    devices,
}: {
    conversation: Conversation | null;
    submissionKey: string;
    blocked: boolean;
    models: ChatWorkspaceProps['registeredModels'];
    combos?: ChatWorkspaceProps['registeredCombos'];
    devices: ChatWorkspaceProps['devices'];
    limits: ChatWorkspaceProps['messageLimits'];
    onOpenFiles: () => void;
}) {
    const defaultModel =
        models.find((model) => model.is_default) ??
        models.find((model) => model.adapter_supported);
    const form = useForm({
        key: submissionKey,
        content: '',
        model_id: defaultModel?.id ?? (null as string | null),
        combo_id: null as string | null,
        reasoning_effort: '' as string,
    });
    const selectedId = conversation?.model_id ?? form.data.model_id;
    const selectedComboId = conversation?.combo_id ?? form.data.combo_id;
    const selectedEffort = conversation?.reasoning_effort ?? form.data.reasoning_effort;
    const selected = models.find((model) => model.id === selectedId);
    const supportedEfforts = selected?.reasoning_effort_list?.length
        ? selected.reasoning_effort_list
        : ['low', 'medium', 'high'];
    const textarea = useRef<HTMLTextAreaElement>(null);

    useLayoutEffect(() => {
        if (!textarea.current) return;
        textarea.current.style.height = 'auto';
        textarea.current.style.height = `${Math.min(textarea.current.scrollHeight, 200)}px`;
    }, [form.data.content]);

    const bytes = new TextEncoder().encode(form.data.content).length;
    const oversized =
        bytes > limits.bytes ||
        new TextEncoder().encode(JSON.stringify(form.data)).length > limits.envelopeBytes;
    const disabled =
        !!conversation?.archived_at || blocked || (!selectedComboId && !!selectedId && !selected?.selectable);

    function send(event?: FormEvent) {
        event?.preventDefault();
        if (disabled || oversized || form.processing || !form.data.content.trim()) return;
        form.transform((data) =>
            conversation
                ? { key: data.key, content: data.content }
                : {
                      key: data.key,
                      content: data.content,
                      model_id: data.combo_id ? null : data.model_id,
                      combo_id: data.combo_id,
                      reasoning_effort: data.reasoning_effort || null,
                  },
        );
        form.post(conversation ? `/chat/${conversation.id}/messages` : '/chat/start', {
            preserveScroll: true,
            onSuccess: () =>
                form.setData({ ...form.data, key: crypto.randomUUID(), content: '' }),
        });
    }

    function updateEffort(value: string) {
        if (!conversation) {
            form.setData('reasoning_effort', value);
            return;
        }
        router.patch(
            `/chat/${conversation.id}`,
            { reasoning_effort: value || null },
            { preserveScroll: true },
        );
    }

    function keyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            event.preventDefault();
            send();
        }
    }

    const errorMessage =
        form.errors.content ||
        form.errors.key ||
        form.errors.model_id ||
        (selectedId && !selected?.selectable
            ? 'Selected model is disabled or unsupported. Choose an active supported model.'
            : '') ||
        (oversized ? 'Message exceeds the transport budget.' : '');

    return (
        <form onSubmit={send} className="chat-composer">
            <label htmlFor="chat-message" className="sr-only">
                Message
            </label>
            <textarea
                ref={textarea}
                id="chat-message"
                rows={2}
                maxLength={limits.characters}
                value={form.data.content}
                onChange={(event) => form.setData('content', event.target.value)}
                onKeyDown={keyDown}
                disabled={disabled || form.processing}
                aria-describedby="composer-error composer-help"
                placeholder={
                    conversation?.archived_at
                        ? 'Restore this conversation to continue'
                        : blocked
                          ? 'Waiting for current task to finish…'
                          : 'Ask anything, plan work, or start a task…'
                }
            />
            <div className="mt-1 flex items-center gap-1">
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Attachments and artifacts"
                                onClick={onOpenFiles}
                            />
                        }
                    >
                        <Paperclip className="size-4" />
                    </TooltipTrigger>
                    <TooltipContent>Files & artifacts</TooltipContent>
                </Tooltip>
                <ModelSelector
                    models={models}
                    combos={combos}
                    selectedId={selectedId}
                    selectedComboId={selectedComboId}
                    conversationId={conversation?.id}
                    onSelect={(id) => form.setData('model_id', id)}
                    onSelectCombo={(id) => form.setData('combo_id', id)}
                    disabled={blocked || !!conversation?.archived_at}
                />
                <select
                    aria-label="Reasoning effort"
                    disabled={blocked || !!conversation?.archived_at}
                    value={selectedEffort ?? ''}
                    onChange={(event) => updateEffort(event.target.value)}
                    className="h-7 rounded-md bg-transparent px-1.5 text-xs text-muted-foreground outline-none hover:bg-muted hover:text-foreground"
                >
                    <option value="">Reasoning: Auto</option>
                    {supportedEfforts.map((effort) => (
                        <option key={effort} value={effort}>
                            Reasoning: {effort}
                        </option>
                    ))}
                </select>
                <ExecutionSettingsPopover
                    key={`exec-${conversation?.id ?? 'new'}`}
                    conversation={conversation}
                    devices={devices}
                    disabled={!!conversation?.archived_at}
                />
                <span className="ml-auto text-[11px] tabular-nums text-muted-foreground">
                    {bytes > limits.bytes * 0.7 ? `${bytes}/${limits.bytes} B` : ''}
                </span>
                <Button
                    type="submit"
                    size="icon"
                    className="rounded-xl"
                    aria-label="Send message"
                    disabled={disabled || oversized || form.processing || !form.data.content.trim()}
                >
                    <ArrowUp className="size-4" />
                </Button>
            </div>
            {errorMessage && (
                <p id="composer-error" role="alert" className="mt-1.5 text-xs text-destructive">
                    {errorMessage}
                </p>
            )}
            <span id="composer-help" className="sr-only">
                Enter to send, Shift+Enter for a new line. {limits.characters} characters and{' '}
                {limits.bytes} UTF-8 bytes maximum.
            </span>
        </form>
    );
}

function MessageStatus({ message, onActivity }: { message: Message; onActivity: () => void }) {
    const cancel = useForm({});
    const failover = useForm({});
    const active = ['pending', 'claimed', 'running', 'unknown'].includes(message.status);
    const canFailover = ['failed', 'interrupted'].includes(message.status);

    if (message.status === 'succeeded') {
        return null;
    }

    const toneClass =
        message.status === 'failed' || message.status === 'unknown'
            ? 'text-destructive'
            : message.status === 'running' || message.status === 'claimed'
              ? 'text-primary'
              : 'text-muted-foreground';

    return (
        <div className="mt-3 space-y-2 text-xs">
            <div className="flex flex-wrap items-center gap-2">
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <button
                                type="button"
                                onClick={onActivity}
                                className={`inline-flex items-center gap-1.5 rounded-full bg-muted/70 px-2.5 py-0.5 font-medium hover:bg-muted ${toneClass}`}
                            />
                        }
                    >
                        <Circle className="size-1.5 fill-current" />
                        {stateLabels[message.status]}
                    </TooltipTrigger>
                    <TooltipContent>{stateHints[message.status]}</TooltipContent>
                </Tooltip>
                <button
                    type="button"
                    onClick={onActivity}
                    className="text-muted-foreground hover:text-foreground"
                >
                    Activity
                </button>
                {active && !message.cancel_requested_at && (
                    <Button
                        size="xs"
                        variant="ghost"
                        disabled={cancel.processing}
                        onClick={() =>
                            cancel.post(`/tasks/${message.task_id}/cancel`, {
                                preserveScroll: true,
                            })
                        }
                    >
                        Cancel
                    </Button>
                )}
                {canFailover && (
                    <Button
                        size="xs"
                        variant="outline"
                        disabled={failover.processing}
                        onClick={() =>
                            failover.post(`/tasks/${message.task_id}/failover`, {
                                preserveScroll: true,
                            })
                        }
                    >
                        Continue on alternative
                    </Button>
                )}
            </div>
            {message.cancel_requested_at && active && (
                <p role="status" className="text-muted-foreground">
                    {message.cancel_acknowledged_at
                        ? 'Cancellation acknowledged; awaiting settlement.'
                        : 'Cancellation requested; awaiting the original device.'}
                </p>
            )}
            {message.partial_text && !message.content && (
                <p className="text-muted-foreground">Partial output · awaiting final confirmation</p>
            )}
            {message.status === 'unknown' && (
                <p className="text-destructive">
                    Reconnect the original device to reconcile its journal. Do not resubmit.{' '}
                    <Link href={`/tasks/${message.task_id}`} className="underline">
                        Recovery details
                    </Link>
                </p>
            )}
        </div>
    );
}

export default function ChatWorkspace({
    conversation,
    messages,
    submissionKey,
    devices,
    unsettled,
    activity = [],
    checkpoints = [],
    projects = [],
    files = [],
    messageLimits,
    registeredModels = [],
    registeredCombos = [],
}: ChatWorkspaceProps) {
    const [panel, setPanel] = useState<Panel>(null);
    const [helpOpen, setHelpOpen] = useState(false);
    const create = useForm({ key: submissionKey, title: 'New conversation', project_id: '' });

    const ordered = [...(messages?.data ?? [])].reverse();
    const empty = ordered.length === 0;
    const recentDevice = devices.find((device) => device.availability === 'recent_heartbeat');
    const activeProject = conversation?.project_id
        ? projects.find((project) => project.id === conversation.project_id)
        : null;

    usePoll(unsettled ? 5000 : 30000, {
        only: [
            'registeredModels',
            'messages',
            'devices',
            'workspaceNavigation',
            'unsettled',
            'activity',
            'checkpoints',
            'files',
        ],
    });

    const toolbar = (
        <div className="flex items-center gap-1.5">
            {activeProject && (
                <Badge variant="secondary" className="hidden max-w-36 truncate font-normal sm:inline-flex">
                    <Folder className="size-3" />
                    <span className="truncate">{activeProject.name}</span>
                </Badge>
            )}
            <Tooltip>
                <TooltipTrigger
                    render={
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            aria-label="Workspace help"
                            onClick={() => setHelpOpen(true)}
                        />
                    }
                >
                    <HelpCircle className="size-4 text-muted-foreground" />
                </TooltipTrigger>
                <TooltipContent>Workspace guide & limits</TooltipContent>
            </Tooltip>
            {conversation && (
                <ConversationActions
                    key={`actions-${conversation.id}`}
                    conversation={conversation}
                    projects={projects}
                    onOpenPanel={setPanel}
                />
            )}
        </div>
    );

    return (
        <AppLayout title={conversation?.title ?? 'AI workspace'} toolbar={toolbar}>
            <section className={`chat-workspace ${empty ? 'is-empty' : ''}`}>
                <div className="chat-scroll">
                    <div className="chat-thread">
                        {empty && (
                            <div className="chat-empty">
                                <Orbit className="mb-4 size-7 text-primary" aria-hidden="true" />
                                <h1>What would you like to work on?</h1>
                                <p>Ask a question, plan work, or continue in a project.</p>
                            </div>
                        )}
                        {messages?.next_page_url && (
                            <Link
                                href={messages.next_page_url}
                                className="mb-6 block text-center text-xs text-muted-foreground hover:text-foreground"
                            >
                                Load older messages
                            </Link>
                        )}
                        <div role="log" aria-label="Conversation messages" className="space-y-8">
                            {ordered.map((message) => (
                                <article
                                    key={message.id}
                                    aria-label={`${message.role} message`}
                                    className={`chat-message group ${message.role === 'user' ? 'is-user' : 'is-assistant'}`}
                                >
                                    {message.role === 'user' ? (
                                        <div className="flex items-start gap-2">
                                            <div className="min-w-0 flex-1">
                                                <MessageContent content={message.content ?? ''} />
                                            </div>
                                            {message.content !== null && (
                                                <Tooltip>
                                                    <TooltipTrigger
                                                        render={
                                                            <Button
                                                                size="icon-xs"
                                                                variant="ghost"
                                                                className="shrink-0 opacity-0 transition-opacity group-hover:opacity-100 focus:opacity-100"
                                                                aria-label="Copy user message"
                                                                onClick={() => copyText(message.content ?? '')}
                                                            />
                                                        }
                                                    >
                                                        <Copy className="size-3" />
                                                    </TooltipTrigger>
                                                    <TooltipContent>Copy</TooltipContent>
                                                </Tooltip>
                                            )}
                                        </div>
                                    ) : (
                                        <>
                                            <div className="mb-1.5 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                <span className="font-medium">Personal AI</span>
                                                <div className="flex items-center gap-0.5 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                                                    {message.content !== null && (
                                                        <Tooltip>
                                                            <TooltipTrigger
                                                                render={
                                                                    <Button
                                                                        size="icon-xs"
                                                                        variant="ghost"
                                                                        aria-label="Copy assistant message"
                                                                        onClick={() => copyText(message.content ?? '')}
                                                                    />
                                                                }
                                                            >
                                                                <Copy className="size-3" />
                                                            </TooltipTrigger>
                                                            <TooltipContent>Copy</TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    <Tooltip>
                                                        <TooltipTrigger
                                                            render={
                                                                <Button
                                                                    size="icon-xs"
                                                                    variant="ghost"
                                                                    aria-label="View execution activity"
                                                                    onClick={() => setPanel('activity')}
                                                                />
                                                            }
                                                        >
                                                            <Activity className="size-3" />
                                                        </TooltipTrigger>
                                                        <TooltipContent>Execution activity</TooltipContent>
                                                    </Tooltip>
                                                </div>
                                            </div>
                                            {message.content || message.partial_text ? (
                                                <MessageContent
                                                    content={message.content ?? message.partial_text ?? ''}
                                                />
                                            ) : (
                                                <p className="text-sm text-muted-foreground">
                                                    {message.status === 'pending'
                                                        ? 'Queued for your device.'
                                                        : 'No confirmed response yet.'}
                                                </p>
                                            )}
                                            <MessageStatus
                                                message={message}
                                                onActivity={() => setPanel('activity')}
                                            />
                                        </>
                                    )}
                                </article>
                            ))}
                        </div>
                        {messages?.prev_page_url && (
                            <Link
                                href={messages.prev_page_url}
                                className="mt-6 block text-center text-xs text-muted-foreground hover:text-foreground"
                            >
                                Newer messages
                            </Link>
                        )}
                    </div>
                </div>
                <div className="chat-compose-area">
                    {messageLimits && (
                        <Composer
                            key={`composer-${conversation?.id ?? 'new'}`}
                            conversation={conversation}
                            submissionKey={submissionKey}
                            blocked={unsettled}
                            limits={messageLimits}
                            onOpenFiles={() => setPanel('files')}
                            models={registeredModels}
                            combos={registeredCombos}
                            devices={devices}
                        />
                    )}
                    <div className="chat-footnote">
                        <Tooltip>
                            <TooltipTrigger
                                render={
                                    <Link
                                        href="/devices"
                                        className="inline-flex items-center gap-1.5 hover:text-foreground"
                                    />
                                }
                            >
                                <Circle
                                    className={`size-1.5 fill-current ${
                                        recentDevice ? 'text-emerald-500' : 'text-muted-foreground'
                                    }`}
                                />
                                {recentDevice ? `${recentDevice.name} · Ready` : 'No device connected'}
                            </TooltipTrigger>
                            <TooltipContent>
                                {recentDevice
                                    ? 'Recent device heartbeat detected. Local execution only, no paid fallback.'
                                    : 'Pair or start your local device companion to run tasks.'}
                            </TooltipContent>
                        </Tooltip>
                        {unsettled && (
                            <span className="text-muted-foreground">
                                Waiting for current task to settle
                            </span>
                        )}
                    </div>
                </div>
            </section>

            <Sheet open={panel !== null} onOpenChange={(open) => !open && setPanel(null)}>
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>
                            {panel === 'files' ? 'Files & artifacts' : 'Execution activity'}
                        </SheetTitle>
                        <SheetDescription>
                            {panel === 'files'
                                ? 'Private files attached to this conversation.'
                                : 'Reported device events and recovery checkpoints.'}
                        </SheetDescription>
                    </SheetHeader>
                    <div className="px-5 pb-6">
                        {panel === 'files' && conversation && (
                            <ConversationFiles conversation={conversation} files={files} />
                        )}
                        {panel === 'files' && !conversation && (
                            <form
                                className="space-y-4"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    create.post('/chat');
                                }}
                            >
                                <p className="text-xs text-muted-foreground">
                                    Create this conversation first to upload private files or link a
                                    project.
                                </p>
                                <label className="block text-xs text-muted-foreground">
                                    Project (optional)
                                    <select
                                        className="workspace-select"
                                        value={create.data.project_id}
                                        onChange={(event) =>
                                            create.setData('project_id', event.target.value)
                                        }
                                    >
                                        <option value="">No project</option>
                                        {projects.map((project) => (
                                            <option key={project.id} value={project.id}>
                                                {project.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {Object.values(create.errors).map((error) => (
                                    <p key={error} role="alert" className="text-xs text-destructive">
                                        {error}
                                    </p>
                                ))}
                                <Button size="sm" disabled={create.processing}>
                                    {create.processing ? 'Creating…' : 'Create conversation'}
                                </Button>
                            </form>
                        )}
                        {panel === 'activity' && (
                            <div className="space-y-4 text-xs">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-muted-foreground">
                                        Device timeline · unknown work is never replayed
                                    </span>
                                    <Button
                                        size="xs"
                                        variant="outline"
                                        onClick={() =>
                                            router.reload({
                                                only: [
                                                    'messages',
                                                    'activity',
                                                    'checkpoints',
                                                    'unsettled',
                                                ],
                                            })
                                        }
                                    >
                                        <RefreshCw className="size-3" />
                                        Refresh
                                    </Button>
                                </div>
                                <div className="space-y-3">
                                    {activity.length ? (
                                        activity.map((event, index) => (
                                            <div
                                                key={`${event.task_id}-${index}`}
                                                className="flex items-start gap-2.5 rounded-lg border bg-card/50 p-2.5"
                                            >
                                                <Activity className="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-medium capitalize">
                                                        {event.kind.replaceAll('_', ' ')}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {event.created_at} UTC
                                                    </p>
                                                </div>
                                                <Link
                                                    href={`/tasks/${event.task_id}`}
                                                    className="shrink-0 text-primary hover:underline"
                                                >
                                                    Details
                                                </Link>
                                            </div>
                                        ))
                                    ) : (
                                        <p className="py-4 text-center text-muted-foreground">
                                            No execution events recorded yet.
                                        </p>
                                    )}
                                </div>
                                {checkpoints.length > 0 && (
                                    <div className="space-y-2 border-t pt-3">
                                        <p className="font-medium">Checkpoints</p>
                                        {checkpoints.map((checkpoint, index) => (
                                            <pre
                                                key={index}
                                                className="whitespace-pre-wrap break-words rounded-lg bg-muted p-2.5 text-xs"
                                            >
                                                {checkpoint.summary}
                                            </pre>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </SheetContent>
            </Sheet>

            {messageLimits && (
                <WorkspaceHelpDialog
                    open={helpOpen}
                    onOpenChange={setHelpOpen}
                    limits={messageLimits}
                />
            )}
        </AppLayout>
    );
}
