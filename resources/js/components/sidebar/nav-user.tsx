import { router } from '@inertiajs/react';
import { ChevronDown, ChevronsUpDown, LogOut, Moon, Sun } from 'lucide-react';
import { useTheme } from 'next-themes';
import { useState } from 'react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { AuthUser } from '@/types';

export function NavUser({
    user,
    placement = 'sidebar',
}: {
    user: AuthUser;
    placement?: 'sidebar' | 'appbar';
}) {
    const appbar = placement === 'appbar';
    const { isMobile } = useSidebar();
    const { resolvedTheme, setTheme } = useTheme();
    const [loggingOut, setLoggingOut] = useState(false);

    const initials = user.name
        .split(/\s+/)
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

    function handleLogout() {
        router.post(
            '/logout',
            {},
            {
                onStart: () => setLoggingOut(true),
                onFinish: () => setLoggingOut(false),
            },
        );
    }

    function handleToggleTheme() {
        setTheme(resolvedTheme === 'dark' ? 'light' : 'dark');
    }

    return (
        <SidebarMenu className={appbar ? 'w-auto' : undefined}>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={
                            appbar ? (
                                <Button
                                    variant="ghost"
                                    className="h-9 gap-3 px-2 text-xs font-normal text-muted-foreground"
                                    aria-label={`Account menu for ${user.name}`}
                                    title={user.name}
                                />
                            ) : (
                                <SidebarMenuButton
                                    size="lg"
                                    className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                                />
                            )
                        }
                    >
                        {appbar ? (
                            <>
                                <span className="hidden max-w-40 truncate sm:inline">
                                    {user.name}
                                </span>
                                <ChevronDown className="hidden size-3.5 sm:block" aria-hidden="true" />
                                <Avatar className="size-8 rounded-full border">
                                    <AvatarFallback className="rounded-full bg-muted text-[10px] text-foreground">
                                        {initials || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                            </>
                        ) : (
                            <>
                                <Avatar className="h-8 w-8 rounded-full border border-sidebar-border">
                                    <AvatarFallback className="rounded-full bg-background text-[11px]">
                                        {initials || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="grid flex-1 gap-1 text-left text-[11px] leading-tight">
                                    <span className="truncate font-medium">{user.name}</span>
                                    <span className="truncate text-[10px] text-muted-foreground">
                                        {user.email}
                                    </span>
                                </div>
                                <ChevronsUpDown className="ml-auto size-4" />
                            </>
                        )}
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg [&_[data-slot=dropdown-menu-item]]:text-[11px]"
                        side={appbar || isMobile ? 'bottom' : 'right'}
                        align="end"
                        sideOffset={4}
                    >
                        <DropdownMenuGroup>
                            <DropdownMenuLabel className="p-0 font-normal">
                                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-[11px]">
                                    <Avatar className="h-8 w-8 rounded-lg">
                                        <AvatarFallback className="rounded-lg">
                                            {initials || 'U'}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div className="grid flex-1 text-left text-[11px] leading-tight">
                                        <span className="truncate font-medium">{user.name}</span>
                                        <span className="truncate text-[10px] text-muted-foreground">
                                            {user.email}
                                        </span>
                                    </div>
                                </div>
                            </DropdownMenuLabel>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem onClick={handleToggleTheme}>
                                {resolvedTheme === 'dark' ? <Sun /> : <Moon />}
                                {resolvedTheme === 'dark' ? 'Switch to light' : 'Switch to dark'}
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            disabled={loggingOut}
                            onClick={handleLogout}
                        >
                            <LogOut />
                            {loggingOut ? 'Logging out...' : 'Log out'}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
