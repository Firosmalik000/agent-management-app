import { Head, Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import type { SharedProps } from '@/types';

interface AuthLayoutProps extends PropsWithChildren {
    title: string;
    heading: string;
    description: string;
}

export default function AuthLayout({
    title,
    heading,
    description,
    children,
}: AuthLayoutProps) {
    const { name } = usePage<SharedProps>().props;

    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6">
                <div className="w-full max-w-md space-y-6">
                    <div className="text-center">
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 text-sm font-semibold tracking-tight text-neutral-900 dark:text-neutral-100"
                        >
                            {name}
                        </Link>
                        <h1 className="mt-4 text-2xl font-semibold tracking-tight text-neutral-900 dark:text-neutral-100">
                            {heading}
                        </h1>
                        <p className="mt-1.5 text-sm text-neutral-600 dark:text-neutral-400">
                            {description}
                        </p>
                    </div>

                    <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs dark:border-neutral-800 dark:bg-neutral-900 sm:p-8">
                        {children}
                    </div>
                </div>
            </div>
        </>
    );
}
