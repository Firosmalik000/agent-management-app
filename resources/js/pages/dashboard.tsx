import { usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import type { SharedProps } from '@/types';

export default function Dashboard() {
    const { auth } = usePage<SharedProps>().props;

    return (
        <AppLayout title="Dashboard">
            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-neutral-900 dark:text-neutral-100">
                        Dashboard
                    </h1>
                    <p className="mt-1 text-sm text-neutral-600 dark:text-neutral-400">
                        Signed in as {auth.user?.email}
                    </p>
                </div>

                <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs dark:border-neutral-800 dark:bg-neutral-900">
                    <h2 className="text-sm font-medium text-neutral-900 dark:text-neutral-100">
                        Account Status
                    </h2>
                    <dl className="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-neutral-500 dark:text-neutral-400">Name</dt>
                            <dd className="mt-0.5 font-medium text-neutral-900 dark:text-neutral-100">
                                {auth.user?.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-neutral-500 dark:text-neutral-400">
                                Two-Factor Authentication
                            </dt>
                            <dd className="mt-0.5 font-medium text-neutral-900 dark:text-neutral-100">
                                {auth.user?.two_factor_enabled ? 'Enabled' : 'Not enabled'}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
        </AppLayout>
    );
}
