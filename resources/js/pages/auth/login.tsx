import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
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

                <FormField
                    id="password"
                    label="Password"
                    type="password"
                    autoComplete="current-password"
                    required
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                    labelAction={
                        canResetPassword ? (
                            <Link
                                href="/forgot-password"
                                className="text-xs font-medium text-primary hover:underline"
                            >
                                Forgot password?
                            </Link>
                        ) : undefined
                    }
                />

                <label className="flex items-center gap-2 text-sm text-foreground">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)}
                        className="size-4 rounded border-input accent-primary"
                    />
                    Remember me
                </label>

                <Button type="submit" size="lg" className="w-full" disabled={processing}>
                    {processing ? 'Signing in...' : 'Log in'}
                </Button>
            </form>

            {canRegister && (
                <p className="mt-6 text-center text-sm text-muted-foreground">
                    Don&apos;t have an account?{' '}
                    <Link
                        href="/register"
                        className="font-medium text-primary underline underline-offset-4"
                    >
                        Sign up
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}
