import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { PrimaryButton } from '@/components/primary-button';
import AuthLayout from '@/layouts/auth-layout';

interface LoginProps {
    canResetPassword: boolean;
    canRegister: boolean;
    status?: string;
}

export default function Login({ canResetPassword, canRegister, status }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    }

    return (
        <AuthLayout
            title="Log in"
            heading="Log in to your account"
            description="Enter your email and password below to log in."
        >
            {status && (
                <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-300">
                    {status}
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4">
                <FormField
                    id="email"
                    label="Email address"
                    type="email"
                    autoComplete="email"
                    autoFocus
                    required
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                    placeholder="email@example.com"
                />

                <div className="space-y-1.5">
                    <div className="flex items-center justify-between">
                        <span className="sr-only">Password actions</span>
                        {canResetPassword && (
                            <Link
                                href="/forgot-password"
                                className="ml-auto text-xs font-medium text-neutral-600 hover:text-neutral-900 dark:text-neutral-400 dark:hover:text-neutral-200"
                            >
                                Forgot password?
                            </Link>
                        )}
                    </div>
                    <FormField
                        id="password"
                        label="Password"
                        type="password"
                        autoComplete="current-password"
                        required
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        error={errors.password}
                    />
                </div>

                <label className="flex items-center gap-2 text-sm text-neutral-700 dark:text-neutral-300">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)}
                        className="size-4 rounded border-neutral-300 text-neutral-900 focus:ring-neutral-900 dark:border-neutral-700 dark:bg-neutral-900"
                    />
                    Remember me
                </label>

                <PrimaryButton type="submit" disabled={processing}>
                    {processing ? 'Signing in...' : 'Log in'}
                </PrimaryButton>
            </form>

            {canRegister && (
                <p className="mt-6 text-center text-sm text-neutral-600 dark:text-neutral-400">
                    Don&apos;t have an account?{' '}
                    <Link
                        href="/register"
                        className="font-medium text-neutral-900 underline underline-offset-4 dark:text-neutral-100"
                    >
                        Sign up
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}
