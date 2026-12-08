import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import type { NavigationItem } from './sidebar-navigation';

function matchesItem(currentUrl: string, item: Pick<NavigationItem, 'url' | 'disabled' | 'matchExact' | 'matchPrefix'>): boolean {
    if (item.disabled) return false;

    const [currentPath, currentQuery = ''] = currentUrl.split('?');
    const [targetPath, targetQuery = ''] = item.url.split('?');

    if (item.matchExact) {
        return currentPath === targetPath && currentQuery === targetQuery;
    }

    if (item.matchPrefix) {
        return currentPath.startsWith(`${targetPath}/`);
    }

    if (targetQuery) {
        return currentPath === targetPath && currentQuery === targetQuery;
    }

    if (currentQuery !== '') {
        return false;
    }

    return currentPath === targetPath || (targetPath !== '/' && currentPath.startsWith(`${targetPath}/`));
}

export function NavMain({ items, label, defaultOpen = true }: { label?: string; defaultOpen?: boolean; items: NavigationItem[] }) {
    const currentUrl = usePage().url || '/';
    const hasActiveItem = items.some(
        (item) => matchesItem(currentUrl, item) || item.items?.some((sub) => matchesItem(currentUrl, sub)),
    );
    const [groupOpen, setGroupOpen] = useState<boolean>(defaultOpen || hasActiveItem);
    const [openState, setOpenState] = useState<{
        currentUrl: string;
        overrides: Record<string, boolean>;
    }>(() => ({ currentUrl, overrides: {} }));
    const overrides = openState.currentUrl === currentUrl ? openState.overrides : {};

    const renderItems = (
        <SidebarMenu className="gap-0.5">
            {items.map((item) => {
                const hasSubItems = Boolean(item.items?.length);
                const isActive =
                    matchesItem(currentUrl, item) ||
                    item.items?.some((subItem) => matchesItem(currentUrl, subItem)) === true;
                const open = hasSubItems ? (overrides[item.title] ?? isActive) : undefined;

                return (
                    <Collapsible
                        key={item.title}
                        open={open}
                        onOpenChange={
                            hasSubItems
                                ? (nextOpen) =>
                                      setOpenState({
                                          currentUrl,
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
                                        className="ml-auto size-3.5 transition-transform group-aria-expanded/menu-button:rotate-90"
                                    />
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub className="mr-0 gap-0.5 py-1 pr-0">
                                        {item.items.map((subItem) => (
                                            <SidebarMenuSubItem key={subItem.title}>
                                                <SidebarMenuSubButton
                                                    className="h-8"
                                                    render={<Link href={subItem.url} />}
                                                    isActive={matchesItem(currentUrl, subItem)}
                                                    aria-current={matchesItem(currentUrl, subItem) ? 'page' : undefined}
                                                >
                                                    <span>{subItem.title}</span>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
                                        ))}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </>
                        ) : item.disabled ? (
                            <SidebarMenuButton
                                disabled
                                aria-disabled="true"
                                tooltip={`${item.title} (${item.badgeLabel ?? 'Planned'})`}
                                className="pointer-events-none font-normal opacity-45"
                            >
                                <item.icon />
                                <span>{item.title}</span>
                            </SidebarMenuButton>
                        ) : (
                            <>
                                <SidebarMenuButton
                                    render={<Link href={item.url} />}
                                    tooltip={item.title}
                                    isActive={isActive}
                                    className="font-normal"
                                    title={item.badgeLabel}
                                    aria-current={isActive ? 'page' : undefined}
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
    );

    if (!label) {
        return <SidebarGroup className="px-3 pt-2 pb-1">{renderItems}</SidebarGroup>;
    }

    const effectiveGroupOpen = groupOpen || hasActiveItem;

    return (
        <Collapsible open={effectiveGroupOpen} onOpenChange={setGroupOpen}>
            <SidebarGroup className="px-3 py-1">
                <CollapsibleTrigger
                    render={
                        <button
                            type="button"
                            className="flex h-7 w-full cursor-pointer select-none items-center justify-between rounded-md px-2 text-[10px] font-medium uppercase tracking-wider text-muted-foreground outline-hidden hover:text-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring group-data-[collapsible=icon]:hidden"
                        />
                    }
                >
                    <span>{label}</span>
                    <ChevronRight
                        aria-hidden="true"
                        className={`size-3 transition-transform ${effectiveGroupOpen ? 'rotate-90' : ''}`}
                    />
                </CollapsibleTrigger>
                <CollapsibleContent>{renderItems}</CollapsibleContent>
            </SidebarGroup>
        </Collapsible>
    );
}
