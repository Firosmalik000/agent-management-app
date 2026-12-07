import { useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function TwoFactorChallenge() {
    const [useRecoveryCode, setUseRecoveryCode] = useState(false);
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        code: '',
        recovery_code: '',
    });

    function toggleMode() {
        setUseRecoveryCode((current) => !current);
        clearErrors();
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post('/two-factor-challenge');
    }

    return (
        <AuthLayout
            title="Two-Factor Confirmation"
            heading={useRecoveryCode ? 'Recovery code' : 'Authentication code'}
            description={
                useRecoveryCode
                    ? 'Enter one of your emergency recovery codes to continue.'
                    : 'Enter the authentication code provided by your authenticator application.'
            }
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                {useRecoveryCode ? (
                    <FormField
                        id="recovery_code"
                        label="Recovery code"
                        type="text"
                        autoComplete="one-time-code"
                        autoFocus
                        required
                        value={data.recovery_code}
                        onChange={(e) => setData('recovery_code', e.target.value)}
                        error={errors.recovery_code}
                    />
                ) : (
                    <FormField
                        id="code"
                        label="Authentication code"
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        required
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value)}
                        error={errors.code}
                    />
                )}

                <Button type="submit" size="lg" className="w-full" disabled={processing}>
                    {processing ? 'Verifying...' : 'Continue'}
                </Button>
            </form>

            <div className="mt-4 text-center">
                <button
                    type="button"
                    onClick={toggleMode}
                    className="text-sm font-medium text-primary underline underline-offset-4"
                >
                    {useRecoveryCode ? 'Use an authentication code' : 'Use a recovery code'}
                </button>
            </div>
        </AuthLayout>
    );
}
