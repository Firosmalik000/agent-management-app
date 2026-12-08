import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { SummaryCard } from '@/components/summary-card';
import AppLayout from '@/layouts/app-layout';
import type { Account } from '@/types/resources';

interface ModelUsageRow {
    model: string;
    requests: number;
    succeeded: number;
    failed: number;
    input_tokens: number;
    output_tokens: number;
}

interface RoutingDecisionRow {
    id: string;
    selected_agent: string;
    selected_model_key: string | null;
    reasoning_effort: string | null;
    strategy: string;
    explanation: string;
    fallback_from_task_id: string | null;
    outcome: string | null;
    created_at: string;
}

export default function UsageIndex({
    accounts,
    summary,
    decisions,
}: {
    accounts: Account[];
    summary: {
        tasks_count: number;
        input_tokens: number;
        output_tokens: number;
        by_model: ModelUsageRow[];
    };
    decisions: RoutingDecisionRow[];
}) {
    return (
        <AppLayout title="Usage">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Usage & routing</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Measured task token totals, account rate-limit windows, and routing
                            decisions.
                        </p>
                    </div>
                    <Link
                        href="/resources/accounts"
                        className="text-xs text-primary hover:underline"
                    >
                        Refresh account quotas →
                    </Link>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <SummaryCard
                        title="Recorded tasks"
                        value={summary.tasks_count.toLocaleString()}
                        description="Bounded to latest 100 tasks"
                    />
                    <SummaryCard
                        title="Measured input tokens"
                        value={summary.input_tokens.toLocaleString()}
                        description="Reported by runtime receipts"
                    />
                    <SummaryCard
                        title="Measured output tokens"
                        value={summary.output_tokens.toLocaleString()}
                        description="Unavailable costs omitted"
                    />
                </div>

                {accounts.length > 0 && (
                    <div className="space-y-2.5">
                        <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Synced account windows
                        </h2>
                        <div className="resource-list">
                            {accounts.map((acc) => {
                                const primary = acc.usage_snapshot?.primary;
                                const secondary = acc.usage_snapshot?.secondary;
                                return (
                                    <div key={acc.id} className="resource-row">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2">
                                                <span className="font-medium">
                                                    {acc.email || acc.label}
                                                </span>
                                                {acc.plan_type && (
                                                    <Badge variant="outline">{acc.plan_type}</Badge>
                                                )}
                                            </div>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {primary
                                                    ? `5h: ${primary.remaining_percent ?? '?'}% left`
                                                    : '5h: unavailable'}{' '}
                                                ·{' '}
                                                {secondary
                                                    ? `7d: ${secondary.remaining_percent ?? '?'}% left`
                                                    : '7d: unavailable'}
                                            </p>
                                        </div>
                                        <Badge variant="secondary">
                                            {acc.availability ?? 'unknown'}
                                        </Badge>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                <div className="space-y-2.5">
                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        Usage by model
                    </h2>
                    {summary.by_model.length ? (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-3 py-2">Model</th>
                                        <th className="px-3 py-2">Requests</th>
                                        <th className="px-3 py-2">Succeeded</th>
                                        <th className="px-3 py-2">Failed</th>
                                        <th className="px-3 py-2">Input tokens</th>
                                        <th className="px-3 py-2">Output tokens</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {summary.by_model.map((row) => (
                                        <tr key={row.model}>
                                            <td className="px-3 py-2 font-medium">{row.model}</td>
                                            <td className="px-3 py-2">{row.requests}</td>
                                            <td className="px-3 py-2">{row.succeeded}</td>
                                            <td className="px-3 py-2">{row.failed}</td>
                                            <td className="px-3 py-2">{row.input_tokens.toLocaleString()}</td>
                                            <td className="px-3 py-2">{row.output_tokens.toLocaleString()}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="py-4 text-xs text-muted-foreground">No task usage recorded yet.</p>
                    )}
                </div>

                <div className="space-y-2.5">
                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        Recent routing decisions
                    </h2>
                    {decisions.length ? (
                        <div className="resource-list">
                            {decisions.map((decision) => (
                                <div key={decision.id} className="resource-row">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {decision.selected_model_key || decision.selected_agent}
                                            </span>
                                            <Badge variant="outline">{decision.selected_agent}</Badge>
                                            <Badge variant="outline">{decision.strategy}</Badge>
                                            {decision.reasoning_effort && (
                                                <Badge variant="secondary">
                                                    effort: {decision.reasoning_effort}
                                                </Badge>
                                            )}
                                            {decision.fallback_from_task_id && (
                                                <Badge variant="secondary">Failover handover</Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {decision.explanation}
                                        </p>
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        {decision.created_at}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="py-4 text-xs text-muted-foreground">
                            No routing decisions recorded yet.
                        </p>
                    )}
                </div>
            </section>
        </AppLayout>
    );
}
