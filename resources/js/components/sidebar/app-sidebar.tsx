import { Link, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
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
    const { name } = usePage<SharedProps>().props;

    return (
        <Sidebar variant="sidebar" {...props}>
            <SidebarHeader className="p-3 pb-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            className="h-auto min-h-14 gap-3 rounded-lg p-3"
                            render={<Link href="/dashboard" />}
                        >
                            <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                                <ShieldCheck className="size-4" aria-hidden="true" />
                            </div>
                            <div className="grid flex-1 gap-0.5 text-left text-xs leading-tight">
                                <span className="truncate font-semibold">{name}</span>
                                <span className="truncate text-[10px] text-muted-foreground">
                                    Workspace
                                </span>
                            </div>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent className="gap-3 pb-3">
                {sidebarNavigation.map((section) => (
                    <NavMain key={section.label} label={section.label} items={section.items} />
                ))}
            </SidebarContent>
            <SidebarFooter className="shrink-0 border-t border-sidebar-border p-3">
                <NavUser user={currentUser} />
            </SidebarFooter>
        </Sidebar>
    );
}
