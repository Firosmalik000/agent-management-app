import { useForm } from '@inertiajs/react';
import { Download, Eye, Info, Paperclip, SlidersHorizontal, Upload } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Popover, PopoverContent, PopoverTitle, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type { ChatWorkspaceProps, Conversation } from '@/types/conversations';

export function ConversationFiles({
    conversation,
    files,
}: {
    conversation: Conversation;
    files: ChatWorkspaceProps['files'];
}) {
    const upload = useForm<{ file: File | null; kind: string }>({
        file: null,
        kind: 'attachment',
    });

    return (
        <div className="space-y-4">
            <div className="flex items-center gap-2 rounded-lg bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                <Info className="size-3.5 shrink-0" />
                <span>Private hub storage (max 2 MiB). Local computer files stay private.</span>
            </div>
            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    upload.post(`/chat/${conversation.id}/files`, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => upload.reset(),
                    });
                }}
            >
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-2 rounded-lg border border-dashed px-3 py-2 text-xs text-muted-foreground hover:border-ring hover:text-foreground">
                        <Upload className="size-3.5 shrink-0" />
                        <span className="truncate">
                            {upload.data.file ? upload.data.file.name : 'Choose a file (.txt, .md, .pdf, .png, .jpg)'}
                        </span>
                        <input
                            className="sr-only"
                            aria-label="Upload attachment"
                            type="file"
                            accept=".txt,.md,.pdf,.png,.jpg,.jpeg"
                            onChange={(event) => upload.setData('file', event.target.files?.[0] ?? null)}
                        />
                    </label>
                    <select
                        aria-label="File category"
                        value={upload.data.kind}
                        onChange={(event) => upload.setData('kind', event.target.value)}
                        className="workspace-select mt-0! w-full sm:w-32"
                    >
                        <option value="attachment">Attachment</option>
                        <option value="artifact">Artifact</option>
                    </select>
                </div>
                <Button size="sm" disabled={!upload.data.file || upload.processing}>
                    <Paperclip className="size-3.5" />
                    {upload.processing ? 'Uploading…' : 'Upload file'}
                </Button>
            </form>
            {Object.values(upload.errors).map((error) => (
                <p key={error} role="alert" className="text-xs text-destructive">
                    {error}
                </p>
            ))}
            <ul className="divide-y">
                {files.map((file) => (
                    <li key={file.id} className="flex items-center justify-between gap-3 py-2.5 text-xs">
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">{file.name}</p>
                            <p className="text-muted-foreground">
                                {Math.ceil(file.bytes / 1024)} KiB · {file.kind}
                            </p>
                        </div>
                        <div className="flex shrink-0 items-center gap-1">
                            {['text/plain', 'text/markdown'].includes(file.mime) && (
                                <Tooltip>
                                    <TooltipTrigger
                                        render={
                                            <a
                                                href={`/files/${file.id}/preview`}
                                                target="_blank"
                                                rel="noreferrer"
                                                aria-label={`Preview ${file.name}`}
                                                className="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                            />
                                        }
                                    >
                                        <Eye className="size-3.5" />
                                    </TooltipTrigger>
                                    <TooltipContent>Text preview</TooltipContent>
                                </Tooltip>
                            )}
                            <Tooltip>
                                <TooltipTrigger
                                    render={
                                        <a
                                            href={`/files/${file.id}/download`}
                                            aria-label={`Download ${file.name}`}
                                            className="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                        />
                                    }
                                >
                                    <Download className="size-3.5" />
                                </TooltipTrigger>
                                <TooltipContent>Download</TooltipContent>
                            </Tooltip>
                        </div>
                    </li>
                ))}
                {!files.length && (
                    <li className="py-4 text-center text-xs text-muted-foreground">
                        No files attached to this conversation yet.
                    </li>
                )}
            </ul>
        </div>
    );
}

export function ExecutionSettingsPopover({
    conversation,
    devices,
    disabled,
}: {
    conversation: Conversation | null;
    devices: ChatWorkspaceProps['devices'];
    disabled: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        intelligence_mode: conversation?.intelligence_mode ?? 'adaptive',
        autonomy_mode: conversation?.autonomy_mode ?? 'balanced',
        execution_device_id: conversation?.execution_device_id ?? '',
    });

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <Tooltip>
                <TooltipTrigger
                    render={
                        <PopoverTrigger
                            render={
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label="Execution preferences"
                                    disabled={disabled}
                                />
                            }
                        />
                    }
                >
                    <SlidersHorizontal className="size-4" />
                </TooltipTrigger>
                <TooltipContent>Execution settings</TooltipContent>
            </Tooltip>
            <PopoverContent side="top" align="start" className="w-72 max-w-[calc(100vw-2rem)] p-3.5">
                <div className="mb-3 flex items-center justify-between gap-2">
                    <PopoverTitle className="text-xs font-medium">Execution settings</PopoverTitle>
                    <Tooltip>
                        <TooltipTrigger
                            render={
                                <button
                                    type="button"
                                    aria-label="Execution guarantees"
                                    className="rounded p-0.5 text-muted-foreground hover:text-foreground"
                                />
                            }
                        >
                            <Info className="size-3.5" />
                        </TooltipTrigger>
                        <TooltipContent side="top" className="max-w-60">
                            Saved preferences only. Tools remain disabled, approvals apply, and paid
                            fallback is never used.
                        </TooltipContent>
                    </Tooltip>
                </div>
                {conversation ? (
                    <form
                        className="space-y-2.5 text-xs"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.patch(`/chat/${conversation.id}`, {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                    >
                        <label className="block text-muted-foreground">
                            Intelligence
                            <select
                                className="workspace-select"
                                value={form.data.intelligence_mode}
                                onChange={(event) =>
                                    form.setData('intelligence_mode', event.target.value)
                                }
                            >
                                {['economy', 'adaptive', 'maximum_quality', 'manual'].map((value) => (
                                    <option key={value} value={value}>
                                        {value.replaceAll('_', ' ')}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block text-muted-foreground">
                            Autonomy
                            <select
                                className="workspace-select"
                                value={form.data.autonomy_mode}
                                onChange={(event) => form.setData('autonomy_mode', event.target.value)}
                            >
                                {['strict', 'balanced', 'high'].map((value) => (
                                    <option key={value} value={value}>
                                        {value}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block text-muted-foreground">
                            Device
                            <select
                                className="workspace-select"
                                value={form.data.execution_device_id}
                                onChange={(event) =>
                                    form.setData('execution_device_id', event.target.value)
                                }
                            >
                                <option value="">Any authorized device</option>
                                {devices.map((device) => (
                                    <option key={device.id} value={device.id}>
                                        {device.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {Object.values(form.errors).map((error) => (
                            <p role="alert" key={error} className="text-destructive">
                                {error}
                            </p>
                        ))}
                        <Button size="sm" className="w-full" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Apply settings'}
                        </Button>
                    </form>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        Send your first message to customize device and execution settings for this
                        conversation.
                    </p>
                )}
            </PopoverContent>
        </Popover>
    );
}

export function WorkspaceHelpDialog({
    open,
    onOpenChange,
    limits,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    limits: ChatWorkspaceProps['messageLimits'];
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Workspace guide & limits</DialogTitle>
                    <DialogDescription>
                        How messages, local execution, and recovery behave in this workspace.
                    </DialogDescription>
                </DialogHeader>
                <div className="space-y-3 text-xs leading-relaxed text-muted-foreground">
                    <div>
                        <p className="font-medium text-foreground">Shortcuts & message budget</p>
                        <p>
                            Press <kbd className="rounded bg-muted px-1 py-0.5 text-foreground">Enter</kbd> to
                            send and{' '}
                            <kbd className="rounded bg-muted px-1 py-0.5 text-foreground">Shift+Enter</kbd>{' '}
                            for a new line. Up to {limits.characters.toLocaleString()} characters (
                            {limits.bytes.toLocaleString()} UTF-8 bytes) per message.
                        </p>
                    </div>
                    <div>
                        <p className="font-medium text-foreground">Local execution & safety</p>
                        <p>
                            Tasks run only on your paired local devices with explicit approvals and zero
                            automatic paid fallback. Unknown outcomes are fenced and never retried
                            automatically until your device journal reconciles.
                        </p>
                    </div>
                    <div>
                        <p className="font-medium text-foreground">Private attachments</p>
                        <p>
                            Uploaded attachments stay scoped to your account and conversation (max 2 MiB).
                            Local computer files are never scanned or uploaded automatically.
                        </p>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
