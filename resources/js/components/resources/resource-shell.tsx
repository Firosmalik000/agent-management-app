import { Link, router } from '@inertiajs/react';
import { Info, RefreshCw, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import type { ResourceKind, UsageSnapshot } from '@/types/resources';

export const COMPANION_URL = 'http://127.0.0.1:47321';

export interface CompanionCodexAccount {
    id: string;
    label: string;
    source: string;
    email: string | null;
    plan_type: string | null;
    workspace_name: string | null;
    auth_status: string;
    availability: string;
    rate_limits: UsageSnapshot | null;
    rate_error: string | null;
    usage_summary: { lifetimeTokens?: number | null; currentStreakDays?: number | null } | null;
    last_synced_at: string | null;
}

export interface CompanionCodexPool {
    accounts: Record<string, CompanionCodexAccount>;
    models: {
        model_key: string;
        name: string;
        reasoning_efforts?: string[];
        default_reasoning_effort?: string | null;
    }[];
    default_account_id: string | null;
    last_synced_at: string | null;
}

export async function companionJson<T>(path: string, method: 'GET' | 'POST', body?: unknown, timeoutMs = 15000): Promise<T> {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const response = await fetch(`${COMPANION_URL}${path}`, {
            method,
            headers: body ? { 'Content-Type': 'application/json' } : undefined,
            body: body ? JSON.stringify(body) : undefined,
            signal: controller.signal,
        });
        const data = (await response.json()) as T & { error?: string };
        if (!response.ok) {
            throw new Error(data.error || 'Companion request failed.');
        }
        return data;
    } finally {
        clearTimeout(timer);
    }
}

export function syncPoolToLaravel(
    pool: CompanionCodexPool,
    localDiscovery?: {
        providers?: { name: string; family: string }[];
        accounts?: { label: string; provider_family: string; auth_method: string }[];
        models?: { name: string; provider_family: string; model_key: string }[];
    },
    onDone?: () => void,
) {
    const providers = [...(localDiscovery?.providers ?? [])];
    if (Object.keys(pool.accounts).length > 0 && !providers.some((p) => p.family === 'openai_codex')) {
        providers.push({ name: 'OpenAI Codex', family: 'openai_codex' });
    }

    const codexAccounts = Object.values(pool.accounts).map((acc) => ({
        label: acc.email || acc.label,
        provider_family: 'openai_codex',
        auth_method: 'local_oauth',
        external_ref: acc.id,
        email: acc.email,
        plan_type: acc.plan_type,
        auth_status: acc.auth_status,
        availability: acc.availability,
        is_default: pool.default_account_id === acc.id,
        usage_snapshot: acc.rate_limits,
    }));

    const nonCodexAccounts = (localDiscovery?.accounts ?? []).filter(
        (acc) => acc.provider_family !== 'openai_codex',
    );

    const codexModels = pool.models.map((model) => ({
        name: model.name,
        provider_family: 'openai_codex',
        model_key: model.model_key,
        execution_surface: model.model_key === 'gpt-6-sol' ? 'hermes_codex_text' : 'codex_exec_cli',
        reasoning_efforts: model.reasoning_efforts ?? [],
        default_reasoning_effort: model.default_reasoning_effort ?? null,
    }));

    const otherModels = (localDiscovery?.models ?? [])
        .filter((m) => m.provider_family !== 'openai_codex')
        .map((m) => {
            const raw = m as {
                name: string;
                provider_family: string;
                model_key: string;
                execution_surface?: string;
                reasoning_efforts?: string[];
                default_reasoning_effort?: string | null;
            };
            return {
                name: raw.name,
                provider_family: raw.provider_family,
                model_key: raw.model_key,
                execution_surface: raw.execution_surface ?? 'catalog_only',
                reasoning_efforts: raw.reasoning_efforts ?? [],
                default_reasoning_effort: raw.default_reasoning_effort ?? null,
            };
        });

    router.post(
        '/resources/discover',
        {
            providers,
            accounts: [...codexAccounts, ...nonCodexAccounts],
            models: [...codexModels, ...otherModels],
        },
        { preserveScroll: true, onFinish: onDone },
    );
}

export function DiscoverLocalButton({
    label = 'Discover & sync',
    onPoolUpdated,
}: {
    label?: string;
    onPoolUpdated?: (pool: CompanionCodexPool) => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    async function discover() {
        setBusy(true);
        setError('');
        try {
            const [pool, local] = await Promise.all([
                companionJson<CompanionCodexPool>('/v1/codex/refresh', 'POST', {}, 25000),
                companionJson<{
                    providers?: { name: string; family: string }[];
                    accounts?: { label: string; provider_family: string; auth_method: string }[];
                    models?: { name: string; provider_family: string; model_key: string }[];
                }>('/v1/resources/discover', 'POST', {}, 10000),
            ]);
            onPoolUpdated?.(pool);
            syncPoolToLaravel(pool, local);
        } catch (err) {
            setError(
                err instanceof Error
                    ? err.message
                    : 'Ensure your local companion is running on Devices.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="flex flex-col items-end gap-1">
            <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => void discover()}>
                <RefreshCw className={`size-3.5 ${busy ? 'animate-spin' : ''}`} />
                {busy ? 'Syncing…' : label}
            </Button>
            {error && (
                <p role="alert" className="text-xs text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function ResourceShell({
    kind,
    action,
    discoverLabel,
    onPoolUpdated,
    poolSchemaReady = true,
    children,
}: {
    kind: ResourceKind;
    action: ReactNode;
    discoverLabel?: string;
    onPoolUpdated?: (pool: CompanionCodexPool) => void;
    poolSchemaReady?: boolean;
    children: ReactNode;
}) {
    return (
        <AppLayout title="Models & accounts">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1>Models & accounts</h1>
                            <Tooltip>
                                <TooltipTrigger
                                    render={
                                        <button
                                            type="button"
                                            aria-label="Credentials and verification policy"
                                            className="rounded-md p-1 text-muted-foreground hover:text-foreground"
                                        />
                                    }
                                >
                                    <Info className="size-4" />
                                </TooltipTrigger>
                                <TooltipContent className="max-w-72">
                                    Credentials stay isolated on your paired computer. Laravel stores
                                    non-secret account status, rate-limit buckets, and model metadata
                                    only.
                                </TooltipContent>
                            </Tooltip>
                        </div>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Operational accounts, quota windows, and verified model catalogs.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-start gap-2">
                        <DiscoverLocalButton label={discoverLabel} onPoolUpdated={onPoolUpdated} />
                        {action}
                    </div>
                </div>
                {!poolSchemaReady && (
                    <p role="status" className="rounded-lg border bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        Pool persistence columns are awaiting local database migration approval; live
                        companion data remains visible below.
                    </p>
                )}
                <nav aria-label="Resource sections" className="resource-tabs">
                    {(['models', 'providers', 'accounts'] as const).map((tab) => (
                        <Link
                            key={tab}
                            href={`/resources/${tab}`}
                            aria-current={kind === tab ? 'page' : undefined}
                            className={kind === tab ? 'is-active' : ''}
                        >
                            {tab[0].toUpperCase() + tab.slice(1)}
                        </Link>
                    ))}
                </nav>
                {children}
            </section>
        </AppLayout>
    );
}

export function ResourceSearch({
    value,
    onChange,
    placeholder,
}: {
    value: string;
    onChange: (value: string) => void;
    placeholder: string;
}) {
    return (
        <div className="relative max-w-sm">
            <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" />
            <input
                aria-label={placeholder}
                placeholder={placeholder}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="h-9 w-full rounded-lg border border-border bg-transparent pl-9 pr-3 text-sm outline-none focus:border-ring"
            />
        </div>
    );
}

export function ResourceEmpty({ title, description }: { title: string; description: string }) {
    return (
        <div className="py-14 text-center">
            <h2 className="text-lg font-medium">{title}</h2>
            <p className="mx-auto mt-2 max-w-md text-xs leading-6 text-muted-foreground">
                {description}
            </p>
        </div>
    );
}

export function ResourceState({ value }: { value: string }) {
    const labels: Record<string, string> = {
        rate_limited_last_probe: 'Rate-limited · last probe',
        rate_limited: 'Rate-limited',
        available: 'Available',
        unavailable: 'Unavailable',
        authenticated: 'Authenticated',
        authenticated_pool: 'App Server verified',
        switcher_managed: 'Codex Switcher',
        switcher_standby: 'Switcher standby',
        not_verified: 'Not verified',
        not_live_verified: 'Not live-verified',
        bounded_adapter: 'Bounded adapter',
        metadata_only: 'Catalog only',
        existing_adapter: 'Hermes adapter',
        codex_catalog: 'Codex catalog',
    };
    return <span className="text-xs text-muted-foreground">{labels[value] ?? value.replaceAll('_', ' ')}</span>;
}
