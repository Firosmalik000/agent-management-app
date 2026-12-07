import { Badge } from '@/components/ui/badge';

export function StatusBadge({
    isActive,
    activeLabel = 'Active',
    inactiveLabel = 'Inactive',
}: {
    isActive: boolean;
    activeLabel?: string;
    inactiveLabel?: string;
}) {
    return (
        <Badge data-active={isActive} variant={isActive ? 'default' : 'secondary'}>
            {isActive ? activeLabel : inactiveLabel}
        </Badge>
    );
}
