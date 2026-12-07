import { Head, usePage } from '@inertiajs/react';
import { type PropsWithChildren, useEffect } from 'react';
import { toast } from 'sonner';
import { AppErrorBoundary } from '@/components/app-error-boundary';
import { AppSidebar } from '@/components/sidebar/app-sidebar';
import { NavUser } from '@/components/sidebar/nav-user';
import { navigationBreadcrumbs } from '@/components/sidebar/sidebar-navigation';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { Separator } from '@/components/ui/separator';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import type { SharedProps } from '@/types';

interface AppLayoutProps extends PropsWithChildren {
    title: string;
}

export default function AppLayout({ title, children }: AppLayoutProps) {
    const page = usePage<SharedProps>();
    const { auth, flash } = page.props;
    const pathname = page.url.split('?')[0] || '/';

    useEffect(() => {
        if (flash.success) toast.success(flash.success);
        if (flash.error) toast.error(flash.error);
        if (flash.status) toast.info(flash.status);
    }, [flash.error, flash.status, flash.success]);

    const currentCrumb = navigationBreadcrumbs
        .filter(
            (item) =>
                pathname === item.url ||
                (item.url !== '/' && pathname.startsWith(`${item.url}/`)),
        )
        .sort((left, right) => right.url.length - left.url.length)[0];

    if (!auth.user) {
        return (
            <>
                <Head title={title} />
                <main className="web-content flex min-w-0 flex-1 flex-col">
                    <AppErrorBoundary resetKey={pathname}>{children}</AppErrorBoundary>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title={title} />
            <SidebarProvider>
                <AppSidebar currentUser={auth.user} />
                <SidebarInset>
                    <header className="web-appbar flex min-h-14 shrink-0 flex-wrap items-center gap-2 border-b py-2">
                        <div className="flex min-w-0 items-center gap-2 px-4">
                            <SidebarTrigger className="-ml-1" />
                            <Separator
                                orientation="vertical"
                                className="mr-2 data-[orientation=vertical]:h-4"
                            />
                            {currentCrumb ? (
                                <Breadcrumb aria-label="Page breadcrumb" className="min-w-0">
                                    <BreadcrumbList className="gap-2 text-xs">
                                        <BreadcrumbItem className="text-muted-foreground">
                                            {currentCrumb.section}
                                        </BreadcrumbItem>
                                        <BreadcrumbSeparator />
                                        <BreadcrumbItem className="min-w-0">
                                            <BreadcrumbPage>{currentCrumb.title}</BreadcrumbPage>
                                        </BreadcrumbItem>
                                    </BreadcrumbList>
                                </Breadcrumb>
                            ) : (
                                <span className="text-xs font-medium text-foreground">{title}</span>
                            )}
                        </div>
                        <div className="ml-auto flex shrink-0 items-center justify-end gap-3 pr-4">
                            <NavUser user={auth.user} placement="appbar" />
                        </div>
                    </header>
                    <main className="web-content flex min-w-0 flex-1 flex-col">
                        <AppErrorBoundary resetKey={pathname}>{children}</AppErrorBoundary>
                    </main>
                </SidebarInset>
            </SidebarProvider>
        </>
    );
}
