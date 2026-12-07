import { Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

type SummaryCardProps = {
    title: string;
    value: ReactNode;
    icon?: ReactNode;
    description?: ReactNode;
    info?: ReactNode;
    infoLabel?: string;
    footer?: ReactNode;
    busy?: boolean;
};

export function SummaryCard({
    title,
    value,
    icon,
    description,
    info,
    infoLabel = `About ${title}`,
    footer,
    busy,
}: SummaryCardProps) {
    return (
        <Card
            data-slot="summary-card"
            role="region"
            aria-label={title}
            aria-busy={busy}
            className="min-w-0 gap-0 overflow-visible bg-card shadow-md"
        >
            <CardContent className="flex min-w-0 flex-1 flex-col gap-3 [overflow-wrap:anywhere]">
                <div className="flex min-h-7 min-w-0 items-start justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-1">
                        <h2 className="min-w-0 text-sm font-normal text-muted-foreground">
                            {title}
                        </h2>
                        {info && (
                            <Popover>
                                <PopoverTrigger
                                    render={
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={infoLabel}
                                            className="size-6 text-muted-foreground"
                                        />
                                    }
                                >
                                    <Info aria-hidden="true" />
                                </PopoverTrigger>
                                <PopoverContent
                                    align="start"
                                    className="max-h-96 w-80 max-w-[calc(100vw-2rem)] space-y-2 overflow-auto text-xs leading-relaxed [overflow-wrap:anywhere]"
                                >
                                    {info}
                                </PopoverContent>
                            </Popover>
                        )}
                    </div>
                    {icon && (
                        <span
                            aria-hidden="true"
                            className="flex size-7 shrink-0 items-center justify-center rounded-md border border-primary/20 bg-accent/60 text-primary [&_svg]:size-4"
                        >
                            {icon}
                        </span>
                    )}
                </div>
                <div
                    data-slot="summary-value"
                    aria-live="polite"
                    className="space-y-1 text-2xl font-semibold tabular-nums"
                >
                    {value}
                </div>
                {description && (
                    <div
                        data-slot="summary-description"
                        className="space-y-1 text-xs font-normal text-muted-foreground"
                    >
                        {description}
                    </div>
                )}
                {footer && (
                    <div data-slot="summary-footer" className="space-y-2 text-xs font-normal">
                        {footer}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
