import type { InputHTMLAttributes } from 'react';

interface FormFieldProps extends InputHTMLAttributes<HTMLInputElement> {
    id: string;
    label: string;
    error?: string;
}

export function FormField({ id, label, error, className = '', ...props }: FormFieldProps) {
    const errorId = error ? `${id}-error` : undefined;

    return (
        <div className="space-y-1.5">
            <label
                htmlFor={id}
                className="block text-sm font-medium text-neutral-800 dark:text-neutral-200"
            >
                {label}
            </label>
            <input
                id={id}
                aria-invalid={error ? true : undefined}
                aria-describedby={errorId}
                className={`block w-full rounded-lg border bg-white px-3 py-2 text-sm text-neutral-900 shadow-2xs transition outline-none placeholder:text-neutral-400 focus-visible:ring-2 focus-visible:ring-neutral-900/20 dark:bg-neutral-900 dark:text-neutral-100 dark:placeholder:text-neutral-500 dark:focus-visible:ring-neutral-100/20 ${
                    error
                        ? 'border-red-500 focus-visible:border-red-600 dark:border-red-500'
                        : 'border-neutral-300 focus-visible:border-neutral-900 dark:border-neutral-700 dark:focus-visible:border-neutral-300'
                } ${className}`}
                {...props}
            />
            {error && (
                <p id={errorId} className="text-xs font-medium text-red-600 dark:text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
