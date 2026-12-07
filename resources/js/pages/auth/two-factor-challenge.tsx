import { useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { FormField } from '@/components/form-field';
import { PrimaryButton } from '@/components/primary-button';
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

                <PrimaryButton type="submit" disabled={processing}>
                    {processing ? 'Verifying...' : 'Continue'}
                </PrimaryButton>
            </form>

            <div className="mt-4 text-center">
                <button
                    type="button"
                    onClick={toggleMode}
                    className="text-sm font-medium text-neutral-600 underline underline-offset-4 hover:text-neutral-900 dark:text-neutral-400 dark:hover:text-neutral-200"
                >
                    {useRecoveryCode ? 'Use an authentication code' : 'Use a recovery code'}
                </button>
            </div>
        </AuthLayout>
    );
}
