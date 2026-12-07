import { Skeleton } from '@/components/ui/skeleton';
import { TableCell, TableRow } from '@/components/ui/table';

export function TableState({
    loading,
    error,
    empty,
    colSpan,
    emptyMessage,
}: {
    loading: boolean;
    error: string | null;
    empty: boolean;
    colSpan: number;
    emptyMessage: string;
}) {
    if (loading) {
        return (
            <TableRow>
                <TableCell colSpan={colSpan}>
                    <Skeleton className="h-20 w-full" />
                </TableCell>
            </TableRow>
        );
    }
    if (error) {
        return (
            <TableRow>
                <TableCell colSpan={colSpan} className="py-10 text-center text-destructive">
                    {error}
                </TableCell>
            </TableRow>
        );
    }
    if (empty) {
        return (
            <TableRow>
                <TableCell colSpan={colSpan} className="py-10 text-center text-muted-foreground">
                    {emptyMessage}
                </TableCell>
            </TableRow>
        );
    }
    return null;
}
