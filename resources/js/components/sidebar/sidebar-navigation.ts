import {
    Activity,
    BarChart3,
    BookOpen,
    Bot,
    Brain,
    CalendarClock,
    CheckSquare,
    Cpu,
    Files,
    Folder,
    GitBranch,
    KeyRound,
    Laptop,
    Layers,
    ListTodo,
    MessageSquare,
    Package,
    Plug,
    RefreshCw,
    Route,
    Settings,
    Shield,
    Sparkles,
    SquarePen,
    TrendingUp,
    type LucideIcon,
} from 'lucide-react';

export interface NavigationChildItem {
    title: string;
    url: string;
}

export interface NavigationItem {
    title: string;
    url: string;
    icon: LucideIcon;
    disabled?: boolean;
    badge?: number;
    badgeLabel?: string;
    matchExact?: boolean;
    matchPrefix?: boolean;
    items?: NavigationChildItem[];
}

export interface NavigationSection {
    label?: string;
    defaultOpen?: boolean;
    items: NavigationItem[];
}

export const sidebarNavigation: NavigationSection[] = [
    {
        defaultOpen: true,
        items: [{ title: 'New chat', url: '/chat', icon: SquarePen, matchExact: true }],
    },
    {
        label: 'WORKSPACE',
        defaultOpen: true,
        items: [
            { title: 'Projects', url: '/projects', icon: Folder },
            { title: 'Conversations', url: '/chat', icon: MessageSquare, matchPrefix: true },
            { title: 'Artifacts', url: '/intelligence?tab=artifacts', icon: Package },
            { title: 'Files', url: '/files', icon: Files, disabled: true, badgeLabel: 'Per-conversation drawer' },
            { title: 'Prompt library', url: '/prompts', icon: BookOpen, disabled: true, badgeLabel: 'Planned' },
        ],
    },
    {
        label: 'AUTOMATION',
        defaultOpen: true,
        items: [
            { title: 'Workflows', url: '/workflows', icon: GitBranch },
            { title: 'Tasks', url: '/workflows?view=tasks', icon: ListTodo },
            { title: 'Schedules', url: '/schedules', icon: CalendarClock, disabled: true, badgeLabel: 'Planned' },
            { title: 'Approvals', url: '/workflows?view=approvals', icon: CheckSquare },
        ],
    },
    {
        label: 'AI MANAGEMENT',
        defaultOpen: false,
        items: [
            { title: 'Agents', url: '/workflows?view=adapters', icon: Bot },
            { title: 'Models', url: '/resources/models', icon: Cpu },
            { title: 'Accounts', url: '/resources/accounts', icon: KeyRound },
            { title: 'Combos', url: '/combos', icon: Layers },
            { title: 'Skills', url: '/intelligence?tab=skills', icon: Sparkles },
            { title: 'Integrations', url: '/resources/providers', icon: Plug },
        ],
    },
    {
        label: 'INTELLIGENCE',
        defaultOpen: false,
        items: [
            { title: 'Memory', url: '/intelligence?tab=memories', icon: Brain },
            { title: 'Knowledge', url: '/intelligence', icon: BookOpen },
            { title: 'Analytics', url: '/analytics', icon: BarChart3, disabled: true, badgeLabel: 'Planned' },
            { title: 'Usage', url: '/usage', icon: Activity },
            { title: 'Learning', url: '/intelligence?tab=evidence', icon: TrendingUp },
            { title: 'Routing', url: '/usage?view=routing', icon: Route },
        ],
    },
    {
        label: 'SYSTEM',
        defaultOpen: false,
        items: [
            { title: 'Devices', url: '/devices', icon: Laptop },
            { title: 'Synchronization', url: '/sync', icon: RefreshCw, disabled: true, badgeLabel: 'Planned' },
            { title: 'Security', url: '/security', icon: Shield, disabled: true, badgeLabel: 'Planned' },
            { title: 'Settings', url: '/settings', icon: Settings, disabled: true, badgeLabel: 'Planned' },
        ],
    },
];

export const navigationBreadcrumbs = sidebarNavigation.flatMap((section) =>
    section.items
        .filter((item) => !item.disabled)
        .flatMap((item) => [
            {
                url: item.url.split('?')[0],
                section: section.label ?? 'Workspace',
                title: item.title,
            },
            ...(item.items ?? []).map((child) => ({
                url: child.url.split('?')[0],
                section: item.title,
                title: child.title,
            })),
        ]),
);
