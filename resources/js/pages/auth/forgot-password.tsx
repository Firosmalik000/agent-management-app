import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

interface ForgotPasswordProps {
    status?: string;
}

export default function ForgotPassword({ status }: ForgotPasswordProps) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post('/forgot-password');
    }

    return (
        <AuthLayout
            title="Forgot password"
            heading="Forgot password"
            description="Enter your email to receive a password reset link."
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

                <Button type="submit" size="lg" className="w-full" disabled={processing}>
                    {processing ? 'Sending...' : 'Email password reset link'}
                </Button>
            </form>

            <p className="mt-6 text-center text-sm text-muted-foreground">
                Or return to{' '}
                <Link
                    href="/login"
                    className="font-medium text-primary underline underline-offset-4"
                >
                    Log in
                </Link>
            </p>
        </AuthLayout>
    );
}
