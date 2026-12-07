import type { ComponentProps, ReactNode } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

interface FormFieldProps extends Omit<ComponentProps<typeof Input>, 'error'> {
    id: string;
    label: string;
    labelAction?: ReactNode;
    error?: string;
}

export function FormField({ id, label, labelAction, error, ...props }: FormFieldProps) {
    const errorId = error ? `${id}-error` : undefined;

    return (
        <Field data-invalid={error ? true : undefined}>
            <div className="flex items-center justify-between gap-2">
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                {labelAction}
            </div>
            <Input
                id={id}
                error={error}
                aria-invalid={error ? true : undefined}
                aria-describedby={errorId}
                {...props}
            />
            {error && <FieldError id={errorId}>{error}</FieldError>}
        </Field>
    );
}
