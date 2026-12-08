import { LayoutDashboard, Plus, type LucideIcon } from 'lucide-react';

export interface NavigationChildItem {
    title: string;
    url: string;
}

export interface NavigationItem {
    title: string;
    url: string;
    icon: LucideIcon;
    badge?: number;
    badgeLabel?: string;
    items?: NavigationChildItem[];
}

export interface NavigationSection {
    label: string;
    items: NavigationItem[];
}

export const sidebarNavigation: NavigationSection[] = [
    {
        label: 'Workspace',
        items: [
            { title: 'New task', url: '/tasks/create', icon: Plus },
            {
                title: 'Dashboard',
                url: '/dashboard',
                icon: LayoutDashboard,
            },
        ],
    },
];

export const navigationBreadcrumbs = sidebarNavigation.flatMap((section) =>
    section.items.flatMap((item) => [
        {
            url: item.url,
            section: section.label,
            title: item.title,
        },
        ...(item.items ?? []).map((child) => ({
            url: child.url,
            section: item.title,
            title: child.title,
        })),
    ]),
);
