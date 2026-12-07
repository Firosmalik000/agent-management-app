import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import type { NavigationItem } from './sidebar-navigation';

function matchesPath(pathname: string, url: string): boolean {
    return pathname === url || (url !== '/' && pathname.startsWith(`${url}/`));
}

export function NavMain({ items, label }: { label?: string; items: NavigationItem[] }) {
    const pathname = usePage().url.split('?')[0] || '/';
    const [openState, setOpenState] = useState<{
        pathname: string;
        overrides: Record<string, boolean>;
    }>(() => ({ pathname, overrides: {} }));
    const overrides = openState.pathname === pathname ? openState.overrides : {};

    return (
        <SidebarGroup className="px-3 py-2">
            {label && (
                <SidebarGroupLabel className="h-7 text-[9px] font-normal uppercase tracking-wider">
                    {label}
                </SidebarGroupLabel>
            )}
            <SidebarMenu className="gap-1">
                {items.map((item) => {
                    const hasSubItems = Boolean(item.items?.length);
                    const isActive =
                        matchesPath(pathname, item.url) ||
                        item.items?.some((subItem) => matchesPath(pathname, subItem.url)) === true;
                    const open = hasSubItems ? (overrides[item.title] ?? isActive) : undefined;

                    return (
                        <Collapsible
                            key={item.title}
                            open={open}
                            onOpenChange={
                                hasSubItems
                                    ? (nextOpen) =>
                                          setOpenState({
                                              pathname,
                                              overrides: {
                                                  ...overrides,
                                                  [item.title]: nextOpen,
                                              },
                                          })
                                    : undefined
                            }
                            render={<SidebarMenuItem />}
                        >
                            {item.items?.length ? (
                                <>
                                    <CollapsibleTrigger
                                        render={
                                            <SidebarMenuButton
                                                tooltip={item.title}
                                                isActive={isActive}
                                                className="font-normal"
                                            />
                                        }
                                    >
                                        <item.icon />
                                        <span>{item.title}</span>
                                        <ChevronRight
                                            aria-hidden="true"
                                            className="size-3.5 transition-transform group-aria-expanded/menu-button:rotate-90"
                                        />
                                    </CollapsibleTrigger>
                                    <CollapsibleContent>
                                        <SidebarMenuSub className="mr-0 gap-0.5 py-1 pr-0">
                                            {item.items.map((subItem) => (
                                                <SidebarMenuSubItem key={subItem.title}>
                                                    <SidebarMenuSubButton
                                                        className="h-8"
                                                        render={<Link href={subItem.url} />}
                                                        isActive={matchesPath(pathname, subItem.url)}
                                                        aria-current={
                                                            pathname === subItem.url
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                    >
                                                        <span>{subItem.title}</span>
                                                    </SidebarMenuSubButton>
                                                </SidebarMenuSubItem>
                                            ))}
                                        </SidebarMenuSub>
                                    </CollapsibleContent>
                                </>
                            ) : (
                                <>
                                    <SidebarMenuButton
                                        render={<Link href={item.url} />}
                                        tooltip={item.title}
                                        isActive={isActive}
                                        className="font-normal"
                                        title={item.badgeLabel}
                                        aria-current={pathname === item.url ? 'page' : undefined}
                                    >
                                        <item.icon />
                                        <span>{item.title}</span>
                                    </SidebarMenuButton>
                                    {item.badge !== undefined && (
                                        <SidebarMenuBadge
                                            className="rounded-full bg-muted text-muted-foreground"
                                            aria-label={item.badgeLabel}
                                        >
                                            {item.badge}
                                        </SidebarMenuBadge>
                                    )}
                                </>
                            )}
                        </Collapsible>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
