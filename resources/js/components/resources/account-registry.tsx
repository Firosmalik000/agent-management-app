import { router, useForm } from '@inertiajs/react';
import { ExternalLink, LogIn, Plus, Star, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { Account, RateLimitBucket, ResourcePageProps, UsageSnapshot } from '@/types/resources';
import {
    type CompanionCodexAccount,
    type CompanionCodexPool,
    ResourceEmpty,
    ResourceSearch,
    ResourceShell,
    ResourceState,
    companionJson,
    syncPoolToLaravel,
} from './resource-shell';

function UsageBucketBar({ label, bucket }: { label: string; bucket: RateLimitBucket }) {
    const used = bucket.used_percent ?? 0;
    const remaining = bucket.remaining_percent;
    const resetLabel = bucket.resets_at ? new Date(bucket.resets_at).toLocaleString() : 'unknown';

    return (
        <div className="space-y-1">
            <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                <span>{label}</span>
                <span>
                    {remaining !== null ? `${remaining}% left (${used}% used)` : 'Unavailable'} · resets{' '}
                    {resetLabel}
                </span>
            </div>
            <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                <div
                    className={`h-full rounded-full ${
                        used >= 90 ? 'bg-destructive' : used >= 70 ? 'bg-amber-500' : 'bg-primary'
                    }`}
                    style={{ width: `${Math.min(100, Math.max(0, used))}%` }}
                />
            </div>
        </div>
    );
}

function UsageDisplay({ usage }: { usage?: UsageSnapshot | null }) {
    if (!usage || (!usage.primary && !usage.secondary)) {
        return <p className="text-[11px] text-muted-foreground">Quota data unavailable</p>;
    }

    return (
        <div className="mt-2 max-w-md space-y-2">
            {usage.primary && <UsageBucketBar label="5h window" bucket={usage.primary} />}
            {usage.secondary && <UsageBucketBar label="7d window" bucket={usage.secondary} />}
        </div>
    );
}

function AccountForm({
    account,
    providers,
    catalog,
    onSaved,
}: Pick<ResourcePageProps, 'providers' | 'catalog'> & {
    account?: Account;
    onSaved: () => void;
}) {
    const providerId = account?.provider_id ?? providers[0]?.id ?? '';
    const provider = providers.find((item) => item.id === providerId);
    const form = useForm({
        label: account?.label ?? '',
        provider_id: providerId,
        auth_method: account?.auth_method ?? catalog[provider?.family ?? 'custom'].auth_methods[0],
        enabled: Boolean(account?.enabled ?? true),
    });
    const current = providers.find((item) => item.id === form.data.provider_id);

    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (account) {
                    form.patch(`/resources/accounts/${account.id}`, { onSuccess: onSaved });
                } else {
                    form.post('/resources/accounts', { onSuccess: onSaved });
                }
            }}
        >
            <FormField
                id="account-label"
                label="Profile label"
                required
                maxLength={100}
                placeholder="e.g. Antigravity personal"
                value={form.data.label}
                onChange={(event) => form.setData('label', event.target.value)}
                error={form.errors.label}
            />
            <label className="block text-xs text-muted-foreground">
                Provider
                <select
                    className="workspace-select"
                    value={form.data.provider_id}
                    onChange={(event) => {
                        const target = providers.find((item) => item.id === event.target.value);
                        form.setData({
                            ...form.data,
                            provider_id: event.target.value,
                            auth_method: catalog[target?.family ?? 'custom'].auth_methods[0],
                        });
                    }}
                >
                    <option value="" disabled>
                        Choose a provider
                    </option>
                    {providers.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </label>
            <label className="block text-xs text-muted-foreground">
                Authentication method
                <select
                    className="workspace-select"
                    value={form.data.auth_method}
                    onChange={(event) => form.setData('auth_method', event.target.value)}
                >
                    {(catalog[current?.family ?? 'custom']?.auth_methods ?? []).map((method) => (
                        <option key={method} value={method}>
                            {method.replaceAll('_', ' ')}
                        </option>
                    ))}
                </select>
            </label>
            <label className="flex items-center gap-2 text-xs">
                <input
                    type="checkbox"
                    checked={form.data.enabled}
                    onChange={(event) => form.setData('enabled', event.target.checked)}
                />
                Enabled
            </label>
            {Object.entries(form.errors)
                .filter(([key]) => key !== 'label')
                .map(([key, error]) => (
                    <p key={key} role="alert" className="text-xs text-destructive">
                        {error}
                    </p>
                ))}
            <Button size="sm" disabled={form.processing || !form.data.provider_id}>
                {form.processing ? 'Saving…' : account ? 'Save profile' : 'Add metadata profile'}
            </Button>
        </form>
    );
}

function AddCodexAccountDialog({
    open,
    onOpenChange,
    onCompleted,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCompleted: (pool: CompanionCodexPool) => void;
}) {
    const [label, setLabel] = useState('');
    const [pending, setPending] = useState<{ profile_id: string; auth_url: string } | null>(null);
    const [status, setStatus] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!open || !pending) return;
        const timer = setInterval(async () => {
            try {
                const res = await companionJson<{
                    completed: boolean;
                    success: boolean;
                    error: string | null;
                    pool: CompanionCodexPool;
                }>('/v1/codex/login/status', 'POST', { profile_id: pending.profile_id }, 5000);
                if (res.completed) {
                    clearInterval(timer);
                    if (res.success) {
                        setPending(null);
                        setStatus('');
                        onCompleted(res.pool);
                        syncPoolToLaravel(res.pool, undefined, () => onOpenChange(false));
                    } else {
                        setError(res.error || 'Codex login did not complete.');
                        setPending(null);
                    }
                }
            } catch {
                // Keep polling briefly while OAuth runs in browser tab.
            }
        }, 2000);
        return () => clearInterval(timer);
    }, [open, pending, onCompleted, onOpenChange]);

    async function startLogin(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setStatus('');
        try {
            const res = await companionJson<{ profile_id: string; login_id: string; auth_url: string }>(
                '/v1/codex/login/start',
                'POST',
                { label: label || 'Codex account' },
                15000,
            );
            setPending({ profile_id: res.profile_id, auth_url: res.auth_url });
            setStatus('Complete sign-in in the opened browser tab…');
            window.open(res.auth_url, '_blank', 'noopener');
        } catch (err) {
            setError(
                err instanceof Error
                    ? err.message
                    : 'Local companion is required to run official Codex OAuth login.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add Codex account</DialogTitle>
                    <DialogDescription>
                        Signs in through official Codex App Server OAuth in an isolated local profile.
                        Your active Codex session and switcher remain untouched.
                    </DialogDescription>
                </DialogHeader>
                {!pending ? (
                    <form onSubmit={(event) => void startLogin(event)} className="space-y-4 text-xs">
                        <label className="block text-muted-foreground">
                            Account label (optional)
                            <Input
                                className="mt-1"
                                maxLength={100}
                                placeholder="e.g. Work Team or Secondary Plus"
                                value={label}
                                onChange={(event) => setLabel(event.target.value)}
                            />
                        </label>
                        {error && (
                            <p role="alert" className="text-destructive">
                                {error}
                            </p>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="ghost" size="sm" onClick={() => onOpenChange(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" size="sm" disabled={busy}>
                                <LogIn className="size-3.5" />
                                {busy ? 'Starting login…' : 'Continue with ChatGPT OAuth'}
                            </Button>
                        </DialogFooter>
                    </form>
                ) : (
                    <div className="space-y-4 text-xs">
                        <p className="text-muted-foreground">{status}</p>
                        <a
                            href={pending.auth_url}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonVariants({ variant: 'outline', size: 'sm' })}
                        >
                            <ExternalLink className="size-3.5" />
                            Open official sign-in page
                        </a>
                        {error && (
                            <p role="alert" className="text-destructive">
                                {error}
                            </p>
                        )}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function AccountRegistry({ accounts, providers, catalog, poolSchemaReady = true }: ResourcePageProps) {
    const [search, setSearch] = useState('');
    const [editor, setEditor] = useState<string | null>(null);
    const [loginOpen, setLoginOpen] = useState(false);
    const [livePool, setLivePool] = useState<CompanionCodexPool | null>(null);
    const [removing, setRemoving] = useState<string | null>(null);

    useEffect(() => {
        let mounted = true;
        companionJson<CompanionCodexPool>('/v1/codex/pool', 'GET', undefined, 1800)
            .then((pool) => {
                if (mounted) setLivePool(pool);
            })
            .catch(() => {});
        return () => {
            mounted = false;
        };
    }, []);

    const poolAccounts: CompanionCodexAccount[] = livePool ? Object.values(livePool.accounts) : [];
    const filteredPool = poolAccounts.filter((acc) =>
        `${acc.label} ${acc.email ?? ''} ${acc.plan_type ?? ''}`.toLowerCase().includes(search.toLowerCase()),
    );
    const filteredRegistry = accounts.filter((account) =>
        `${account.label} ${account.email ?? ''} ${account.provider_name}`
            .toLowerCase()
            .includes(search.toLowerCase()),
    );

    async function setLiveDefault(profileId: string) {
        try {
            const updated = await companionJson<CompanionCodexPool>('/v1/codex/default', 'POST', {
                profile_id: profileId,
            });
            setLivePool(updated);
            syncPoolToLaravel(updated);
        } catch {
            // Ignore transient companion error.
        }
    }

    async function removeLiveAccount(profileId: string) {
        setRemoving(profileId);
        try {
            const updated = await companionJson<CompanionCodexPool>('/v1/codex/account/remove', 'POST', {
                profile_id: profileId,
            });
            setLivePool(updated);
            syncPoolToLaravel(updated);
        } finally {
            setRemoving(null);
        }
    }

    return (
        <ResourceShell
            kind="accounts"
            discoverLabel="Refresh usage"
            onPoolUpdated={setLivePool}
            poolSchemaReady={poolSchemaReady}
            action={
                <div className="flex items-center gap-2">
                    <Button size="sm" variant="outline" disabled={!providers.length} onClick={() => setEditor('new')}>
                        <Plus className="size-3.5" />
                        Add profile
                    </Button>
                    <Button size="sm" onClick={() => setLoginOpen(true)}>
                        <LogIn className="size-3.5" />
                        Add account
                    </Button>
                </div>
            }
        >
            <ResourceSearch value={search} onChange={setSearch} placeholder="Search accounts or plans" />

            {filteredPool.length > 0 ? (
                <div className="space-y-3">
                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Live Codex pool ({filteredPool.length})</span>
                        {livePool?.last_synced_at && (
                            <span>Synced {new Date(livePool.last_synced_at).toLocaleTimeString()}</span>
                        )}
                    </div>
                    <div className="resource-list">
                        {filteredPool.map((acc) => {
                            const isDefault = livePool?.default_account_id === acc.id;
                            return (
                                <article key={acc.id} className="resource-row items-start!">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2 className="font-medium">{acc.email || acc.label}</h2>
                                            {isDefault && <Badge variant="secondary">Default</Badge>}
                                            {acc.plan_type && <Badge variant="outline">{acc.plan_type}</Badge>}
                                            <Badge variant="outline">
                                                {acc.source === 'active_codex'
                                                    ? 'Active CLI'
                                                    : acc.source === 'isolated_app_server'
                                                      ? 'Isolated OAuth'
                                                      : 'Codex Switcher'}
                                            </Badge>
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {acc.workspace_name ? `${acc.workspace_name} · ` : ''}
                                            <ResourceState value={acc.auth_status} /> ·{' '}
                                            <ResourceState value={acc.availability} />
                                        </p>
                                        <UsageDisplay usage={acc.rate_limits} />
                                        {acc.rate_error && !acc.rate_limits && (
                                            <p className="mt-1 text-[11px] text-muted-foreground">
                                                Usage unavailable: {acc.rate_error.slice(0, 120)}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            size="icon-sm"
                                            variant="ghost"
                                            aria-label={`Set ${acc.label} as default`}
                                            disabled={isDefault || acc.auth_status === 'switcher_managed'}
                                            onClick={() => void setLiveDefault(acc.id)}
                                        >
                                            <Star
                                                className={`size-4 ${
                                                    isDefault ? 'fill-primary text-primary' : ''
                                                }`}
                                            />
                                        </Button>
                                        <Button
                                            size="icon-sm"
                                            variant="ghost"
                                            aria-label={`Remove ${acc.label}`}
                                            disabled={removing === acc.id}
                                            onClick={() => void removeLiveAccount(acc.id)}
                                        >
                                            <Trash2 className="size-3.5 text-muted-foreground hover:text-destructive" />
                                        </Button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                </div>
            ) : filteredRegistry.length > 0 ? (
                <div className="resource-list">
                    {filteredRegistry.map((account) => (
                        <article key={account.id} className="resource-row items-start!">
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="font-medium">{account.email || account.label}</h2>
                                    {account.is_default && <Badge variant="secondary">Default</Badge>}
                                    {account.plan_type && <Badge variant="outline">{account.plan_type}</Badge>}
                                    <Badge variant={account.enabled ? 'secondary' : 'outline'}>
                                        {account.enabled ? 'Enabled' : 'Disabled'}
                                    </Badge>
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {account.provider_name} · {account.auth_method.replaceAll('_', ' ')} ·{' '}
                                    <ResourceState value={account.authentication} />
                                </p>
                                <UsageDisplay usage={account.usage_snapshot} />
                            </div>
                            <div className="flex items-center gap-1.5">
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label={`Set ${account.label} as default`}
                                    disabled={account.is_default}
                                    onClick={() =>
                                        router.post(`/resources/accounts/${account.id}/default`, {}, { preserveScroll: true })
                                    }
                                >
                                    <Star
                                        className={`size-4 ${
                                            account.is_default ? 'fill-primary text-primary' : ''
                                        }`}
                                    />
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Edit ${account.label}`}
                                    onClick={() => setEditor(account.id)}
                                >
                                    Edit
                                </Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label={`Remove ${account.label}`}
                                    disabled={removing === account.id}
                                    onClick={() =>
                                        router.delete(`/resources/accounts/${account.id}`, {
                                            preserveScroll: true,
                                            onStart: () => setRemoving(account.id),
                                            onFinish: () => setRemoving(null),
                                        })
                                    }
                                >
                                    <Trash2 className="size-3.5 text-muted-foreground hover:text-destructive" />
                                </Button>
                            </div>
                        </article>
                    ))}
                </div>
            ) : (
                <ResourceEmpty
                    title={search ? 'No matching accounts' : 'No accounts synced yet'}
                    description="Click Refresh usage to read your active Codex pool and Switcher profiles, or click Add account for official ChatGPT OAuth."
                />
            )}

            <AddCodexAccountDialog
                open={loginOpen}
                onOpenChange={setLoginOpen}
                onCompleted={setLivePool}
            />

            <Sheet open={editor !== null} onOpenChange={(open) => !open && setEditor(null)}>
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>{editor === 'new' ? 'Add profile' : 'Edit profile'}</SheetTitle>
                        <SheetDescription>Local profile metadata without secrets.</SheetDescription>
                    </SheetHeader>
                    <div className="px-5 pb-6">
                        <AccountForm
                            key={editor}
                            account={accounts.find((account) => account.id === editor)}
                            providers={providers}
                            catalog={catalog}
                            onSaved={() => setEditor(null)}
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </ResourceShell>
    );
}
