import { Head, usePage } from '@inertiajs/react';
import { type PropsWithChildren, type ReactNode, useEffect } from 'react';
import { toast } from 'sonner';
import { AppErrorBoundary } from '@/components/app-error-boundary';
import { AppSidebar } from '@/components/sidebar/app-sidebar';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import type { SharedProps } from '@/types';

interface AppLayoutProps extends PropsWithChildren {
    title: string;
    toolbar?: ReactNode;
}

export default function AppLayout({ title, children, toolbar }: AppLayoutProps) {
    const page = usePage<SharedProps>();
    const { auth, flash } = page.props;
    const pathname = page.url.split('?')[0] || '/';

    useEffect(() => {
        if (flash.success) toast.success(flash.success);
        if (flash.error) toast.error(flash.error);
        if (flash.status) toast.info(flash.status);
    }, [flash.error, flash.status, flash.success]);

    if (!auth.user) {
        return (
            <>
                <Head title={title} />
                <main id="main-content" className="web-content flex min-w-0 flex-1 flex-col">
                    <AppErrorBoundary resetKey={pathname}>{children}</AppErrorBoundary>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title={title} />
            <a href="#main-content" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:bg-card focus:p-3">Skip to content</a>
            <SidebarProvider>
                <AppSidebar currentUser={auth.user} />
                <SidebarInset>
                    <header className="product-header flex h-13 shrink-0 items-center gap-2.5 px-3 sm:px-5">
                        <SidebarTrigger aria-label="Toggle navigation" />
                        <span className="min-w-0 flex-1 truncate text-sm font-medium">
                            {title === 'AI workspace' ? 'New chat' : title}
                        </span>
                        {toolbar}
                    </header>
                    <main id="main-content" className="web-content flex min-w-0 flex-1 flex-col">
                        <AppErrorBoundary resetKey={pathname}>{children}</AppErrorBoundary>
                    </main>
                </SidebarInset>
            </SidebarProvider>
        </>
    );
}
