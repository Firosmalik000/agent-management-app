import { Head, Link, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import type { SharedProps } from '@/types';

interface AppLayoutProps extends PropsWithChildren {
    title: string;
}

export default function AppLayout({ title, children }: AppLayoutProps) {
    const { name, auth } = usePage<SharedProps>().props;

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen flex flex-col">
                <header className="border-b border-neutral-200 bg-white dark:border-neutral-800 dark:bg-neutral-900">
                    <div className="mx-auto flex h-14 max-w-5xl items-center justify-between px-4 sm:px-6">
                        <div className="flex items-center gap-6">
                            <Link
                                href="/dashboard"
                                className="text-sm font-semibold tracking-tight text-neutral-900 dark:text-neutral-100"
                            >
                                {name}
                            </Link>
                            <nav aria-label="Primary" className="flex items-center gap-4 text-sm">
                                <Link
                                    href="/dashboard"
                                    className="font-medium text-neutral-700 hover:text-neutral-950 dark:text-neutral-300 dark:hover:text-white"
                                >
                                    Dashboard
                                </Link>
                            </nav>
                        </div>

                        {auth.user && (
                            <div className="flex items-center gap-4">
                                <span className="hidden text-sm text-neutral-600 dark:text-neutral-400 sm:inline">
                                    {auth.user.name}
                                </span>
                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-200 px-3 py-1.5 text-xs font-medium text-neutral-700 transition hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-900/20 focus-visible:outline-none dark:border-neutral-700 dark:text-neutral-200 dark:hover:bg-neutral-800"
                                >
                                    <LogOut className="size-3.5" aria-hidden="true" />
                                    Log out
                                </Link>
                            </div>
                        )}
                    </div>
                </header>

                <main className="mx-auto w-full max-w-5xl flex-1 px-4 py-8 sm:px-6">
                    {children}
                </main>
            </div>
        </>
    );
}
