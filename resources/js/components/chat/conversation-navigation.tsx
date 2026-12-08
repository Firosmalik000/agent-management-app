import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, MoreHorizontal, Pencil, Search, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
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
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type { Conversation, ConversationNavigation as ConversationNavigationProps } from '@/types/conversations';

function ConversationItemMenu({
    conversation,
    onRename,
}: {
    conversation: Conversation;
    onRename: (conversation: Conversation) => void;
}) {
    const [open, setOpen] = useState(false);

    function toggleArchive() {
        router.patch(
            `/chat/${conversation.id}`,
            { archived: !conversation.archived_at },
            { preserveScroll: true },
        );
    }

    return (
        <DropdownMenu open={open} onOpenChange={setOpen}>
            <DropdownMenuTrigger
                render={
                    <SidebarMenuAction
                        showOnHover
                        aria-label={`Actions for ${conversation.title}`}
                        onContextMenu={(event) => {
                            event.preventDefault();
                            setOpen(true);
                        }}
                    />
                }
            >
                <MoreHorizontal className="size-3.5" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" side="right" className="w-40">
                <DropdownMenuItem onClick={() => onRename(conversation)}>
                    <Pencil />
                    Rename
                </DropdownMenuItem>
                <DropdownMenuItem onClick={toggleArchive}>
                    {conversation.archived_at ? <ArchiveRestore /> : <Archive />}
                    {conversation.archived_at ? 'Restore' : 'Archive'}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function RenameConversationDialog({
    conversation,
    onClose,
}: {
    conversation: Conversation | null;
    onClose: () => void;
}) {
    const form = useForm({ title: conversation?.title ?? '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        if (!conversation || !form.data.title.trim()) return;
        form.patch(`/chat/${conversation.id}`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    }

    return (
        <Dialog open={conversation !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Rename conversation</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Input
                        autoFocus
                        aria-label="Conversation title"
                        maxLength={120}
                        value={form.data.title}
                        onChange={(event) => form.setData('title', event.target.value)}
                    />
                    {form.errors.title && (
                        <p role="alert" className="text-xs text-destructive">
                            {form.errors.title}
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="ghost" size="sm" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.data.title.trim()}
                        >
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ConversationNavigation({ navigation }: { navigation: ConversationNavigationProps }) {
    const { url } = usePage();
    const { setOpenMobile } = useSidebar();
    const [renaming, setRenaming] = useState<Conversation | null>(null);
    const path = url.split('?')[0];

    function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const values = new FormData(event.currentTarget);
        router.get(
            path,
            { search: String(values.get('search') ?? ''), archived: navigation.archived ? 1 : 0 },
            { preserveState: true },
        );
    }

    function clearSearch() {
        router.get(path, { archived: navigation.archived ? 1 : 0 }, { preserveState: true });
    }

    return (
        <SidebarGroup className="px-3 pt-1 group-data-[collapsible=icon]:hidden">
            <div className="flex items-center justify-between px-1 pb-1">
                <SidebarGroupLabel className="h-6 px-1 text-[11px] font-medium text-muted-foreground">
                    {navigation.archived ? 'Archived' : 'Chats'}
                </SidebarGroupLabel>
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <Link
                                href={`/chat?archived=${navigation.archived ? '0' : '1'}`}
                                aria-label={navigation.archived ? 'Show active chats' : 'Show archived chats'}
                                className={buttonVariants({ variant: 'ghost', size: 'icon-xs' })}
                            />
                        }
                    >
                        {navigation.archived ? <ArchiveRestore className="size-3.5" /> : <Archive className="size-3.5" />}
                    </TooltipTrigger>
                    <TooltipContent side="right">
                        {navigation.archived ? 'Show active chats' : 'Archived chats'}
                    </TooltipContent>
                </Tooltip>
            </div>
            <SidebarGroupContent>
                <form onSubmit={search} className="relative mb-2 px-1">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute left-3 top-2 size-3.5 text-muted-foreground"
                    />
                    <Input
                        key={navigation.search}
                        name="search"
                        aria-label="Search conversations"
                        placeholder="Search chats…"
                        defaultValue={navigation.search}
                        maxLength={120}
                        className="h-8 pl-7.5 pr-7 text-xs"
                    />
                    {navigation.search && (
                        <button
                            type="button"
                            onClick={clearSearch}
                            aria-label="Clear search"
                            className="absolute right-2.5 top-2 text-muted-foreground hover:text-foreground"
                        >
                            <X className="size-3.5" />
                        </button>
                    )}
                </form>
                <SidebarMenu>
                    {navigation.conversations.data.map((conversation) => (
                        <SidebarMenuItem key={conversation.id}>
                            <SidebarMenuButton
                                isActive={path === `/chat/${conversation.id}`}
                                className="pr-7"
                                render={
                                    <Link
                                        href={`/chat/${conversation.id}`}
                                        onClick={() => setOpenMobile(false)}
                                    />
                                }
                            >
                                <span className="truncate">{conversation.title}</span>
                            </SidebarMenuButton>
                            <ConversationItemMenu
                                conversation={conversation}
                                onRename={(target) => setRenaming(target)}
                            />
                        </SidebarMenuItem>
                    ))}
                    {!navigation.conversations.data.length && (
                        <li className="px-2 py-3 text-xs text-muted-foreground">
                            {navigation.search
                                ? 'No matching chats.'
                                : navigation.archived
                                  ? 'No archived chats.'
                                  : 'No chats yet.'}
                        </li>
                    )}
                </SidebarMenu>
                {(navigation.conversations.prev_page_url || navigation.conversations.next_page_url) && (
                    <div className="flex justify-between px-2 pt-2 text-xs text-muted-foreground">
                        {navigation.conversations.prev_page_url ? (
                            <Link href={navigation.conversations.prev_page_url} className="hover:text-foreground">
                                Newer
                            </Link>
                        ) : (
                            <span />
                        )}
                        {navigation.conversations.next_page_url && (
                            <Link href={navigation.conversations.next_page_url} className="hover:text-foreground">
                                Older
                            </Link>
                        )}
                    </div>
                )}
            </SidebarGroupContent>
            {renaming && (
                <RenameConversationDialog
                    key={renaming.id}
                    conversation={renaming}
                    onClose={() => setRenaming(null)}
                />
            )}
        </SidebarGroup>
    );
}
