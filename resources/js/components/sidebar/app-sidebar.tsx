import { Link, usePage } from '@inertiajs/react';
import { ConversationNavigation } from '@/components/chat/conversation-navigation';
import type { ConversationNavigation as ConversationNavigationProps } from '@/types/conversations';
import { Orbit } from 'lucide-react';
import type * as React from 'react';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { AuthUser, SharedProps } from '@/types';
import { NavMain } from './nav-main';
import { NavUser } from './nav-user';
import { sidebarNavigation } from './sidebar-navigation';

export function AppSidebar({
    currentUser,
    ...props
}: React.ComponentProps<typeof Sidebar> & { currentUser: AuthUser }) {
    const { name, workspaceNavigation } = usePage<SharedProps<{ workspaceNavigation?: ConversationNavigationProps }>>().props;

    return (
        <Sidebar collapsible="icon" variant="sidebar" {...props}>
            <SidebarHeader className="p-3 pb-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            className="h-10 gap-2.5 rounded-lg px-2"
                            render={<Link href="/chat" />}
                        >
                            <div className="flex size-7 shrink-0 items-center justify-center text-foreground">
                                <Orbit className="size-5" aria-hidden="true" />
                            </div>
                            <div className="grid flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-semibold">{name}</span>

                            </div>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent className="gap-2 pb-3">
                {sidebarNavigation.map((section, index) => (
                    <NavMain
                        key={section.label ?? `section-${index}`}
                        label={section.label}
                        defaultOpen={section.defaultOpen}
                        items={section.items}
                    />
                ))}
                {workspaceNavigation && <ConversationNavigation navigation={workspaceNavigation} />}
            </SidebarContent>
            <SidebarFooter className="shrink-0 p-3">
                <NavUser user={currentUser} />
            </SidebarFooter>
        </Sidebar>
    );
}
