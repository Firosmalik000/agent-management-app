import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ShieldCheck } from 'lucide-react';
import type { SharedProps } from '@/types';

interface WelcomeProps {
    canRegister: boolean;
}

export default function Welcome({ canRegister }: WelcomeProps) {
    const { name, auth } = usePage<SharedProps>().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col justify-between px-4 py-6 sm:px-6 lg:px-8">
                <header className="mx-auto flex w-full max-w-4xl items-center justify-between">
                    <span className="text-sm font-semibold tracking-tight text-neutral-900 dark:text-neutral-100">
                        {name}
                    </span>

                    <nav aria-label="Authentication" className="flex items-center gap-3">
                        {auth.user ? (
                            <Link
                                href="/dashboard"
                                className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-neutral-800 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-200"
                            >
                                Dashboard
                                <ArrowRight className="size-4" aria-hidden="true" />
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href="/login"
                                    className="rounded-lg px-3.5 py-2 text-sm font-medium text-neutral-700 transition hover:bg-neutral-100 dark:text-neutral-300 dark:hover:bg-neutral-800"
                                >
                                    Log in
                                </Link>
                                {canRegister && (
                                    <Link
                                        href="/register"
                                        className="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-neutral-800 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-200"
                                    >
                                        Register
                                    </Link>
                                )}
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto my-auto w-full max-w-4xl py-16">
                    <div className="rounded-2xl border border-neutral-200 bg-white p-8 shadow-xs dark:border-neutral-800 dark:bg-neutral-900 sm:p-12">
                        <div className="inline-flex items-center gap-2 rounded-full border border-neutral-200 bg-neutral-50 px-3 py-1 text-xs font-medium text-neutral-700 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                            <ShieldCheck className="size-3.5" aria-hidden="true" />
                            Laravel 13 · Inertia v3 · React 19 · TypeScript
                        </div>

                        <h1 className="mt-6 text-3xl font-semibold tracking-tight text-neutral-900 dark:text-neutral-100 sm:text-4xl">
                            Starter foundation is ready.
                        </h1>
                        <p className="mt-3 max-w-2xl text-base leading-relaxed text-neutral-600 dark:text-neutral-400">
                            Inertia React rendering, Fortify authentication, Tailwind CSS v4, and
                            checkpoint governance are wired and verified.
                        </p>

                        <div className="mt-8 flex flex-wrap items-center gap-3">
                            {auth.user ? (
                                <Link
                                    href="/dashboard"
                                    className="inline-flex items-center gap-2 rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-neutral-800 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-200"
                                >
                                    Open Dashboard
                                    <ArrowRight className="size-4" aria-hidden="true" />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/login"
                                        className="inline-flex items-center gap-2 rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-neutral-800 dark:bg-neutral-100 dark:text-neutral-900 dark:hover:bg-neutral-200"
                                    >
                                        Sign in
                                        <ArrowRight className="size-4" aria-hidden="true" />
                                    </Link>
                                    {canRegister && (
                                        <Link
                                            href="/register"
                                            className="inline-flex items-center rounded-lg border border-neutral-300 px-4 py-2.5 text-sm font-medium text-neutral-800 transition hover:bg-neutral-100 dark:border-neutral-700 dark:text-neutral-200 dark:hover:bg-neutral-800"
                                        >
                                            Create account
                                        </Link>
                                    )}
                                </>
                            )}
                        </div>
                    </div>
                </main>

                <footer className="mx-auto w-full max-w-4xl text-xs text-neutral-500 dark:text-neutral-500">
                    {name} · Local environment
                </footer>
            </div>
        </>
    );
}
