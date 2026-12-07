import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

export function PageHeader({
    title,
    description,
    createLabel = '',
    showCreate = true,
    onCreate,
    action,
}: {
    title: string;
    description?: string;
    createLabel?: string;
    showCreate?: boolean;
    onCreate?: () => void;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold">{title}</h1>
                {description && <p className="text-sm text-muted-foreground">{description}</p>}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {action}
                {showCreate && onCreate && (
                    <Button onClick={onCreate}>
                        <Plus />
                        {createLabel}
                    </Button>
                )}
            </div>
        </div>
    );
}
