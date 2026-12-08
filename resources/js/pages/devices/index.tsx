import { Link, router, usePoll } from '@inertiajs/react';
import {
    Activity,
    CheckCircle2,
    ChevronRight,
    ExternalLink,
    HelpCircle,
    Info,
    Laptop,
    Monitor,
    Play,
    Plus,
    RefreshCw,
    ShieldAlert,
    Square,
} from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import type { DeviceStatus } from '@/types/conversations';

const COMPANION_URL = 'http://127.0.0.1:47321';

interface CompanionHealth {
    companion: 'running';
    version: string;
    enrolled: boolean;
    device_id: string | null;
    hub: string | null;
    monitor_active: boolean;
    emergency_stop: boolean;
    execution_permission: string;
    hermes: string;
    provider: string;
    last_heartbeat_at: string | null;
    reconnect_attempts: number;
    last_error: string | null;
}

async function deviceRequest(path: string, method: string, payload?: { name: string }) {
    const cookie = document.cookie.split('; ').find((value) => value.startsWith('XSRF-TOKEN='));
    const response = await fetch(path, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? ''),
        },
        body: payload ? JSON.stringify(payload) : undefined,
    });
    if (response.status === 423) {
        throw new Error('Confirm your password first, then try again.');
    }
    if (!response.ok) {
        let message = '';
        try {
            const payload = (await response.json()) as { message?: string };
            message = payload?.message ?? '';
        } catch {
            message = '';
        }
        throw new Error(
            response.status === 429
                ? 'Too many attempts. Wait a moment before trying again.'
                : response.status === 419
                  ? 'Session refreshed (CSRF). Reload this page and try again.'
                  : message || 'Request failed. Check your session and device name.',
        );
    }

    return response.status === 204
        ? null
        : ((await response.json()) as { code: string; expires_at: string });
}

async function companionRequest<T>(path: string, method: 'GET' | 'POST', body?: unknown, timeoutMs = 1800): Promise<T> {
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
            throw new Error(data.error || 'Companion request failed');
        }
        return data;
    } finally {
        clearTimeout(timer);
    }
}

export default function Devices({
    devices,
    installerCommand,
    passwordConfirmed = false,
    openConnect = false,
}: {
    devices: DeviceStatus[];
    installerCommand?: string;
    passwordConfirmed?: boolean;
    openConnect?: boolean;
}) {
    const [panel, setPanel] = useState<'connect' | 'setup' | string | null>(openConnect ? 'connect' : null);
    const [troubleshootingOpen, setTroubleshootingOpen] = useState(false);
    const [showRevoked, setShowRevoked] = useState(false);
    const [name, setName] = useState('My computer');
    const [pairing, setPairing] = useState<{ code: string; expires_at: string } | null>(null);
    const [pairingStep, setPairingStep] = useState<'idle' | 'creating' | 'confirming'>('idle');
    const [companion, setCompanion] = useState<CompanionHealth | null>(null);
    const [companionBusy, setCompanionBusy] = useState(false);
    const [companionNotice, setCompanionNotice] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    usePoll(15000, { only: ['devices'] });

    const refreshCompanion = useCallback(async () => {
        try {
            const health = await companionRequest<CompanionHealth>('/v1/health', 'GET');
            setCompanion(health);
        } catch {
            setCompanion(null);
        }
    }, []);

    useEffect(() => {
        void refreshCompanion();
    }, [refreshCompanion]);

    useEffect(() => {
        if (panel !== 'connect' && companion?.monitor_active) return;
        const interval = setInterval(() => {
            void refreshCompanion();
        }, 5000);
        return () => clearInterval(interval);
    }, [panel, companion?.monitor_active, refreshCompanion]);

    useEffect(() => {
        if (!pairing) return;
        const timer = setTimeout(
            () => setPairing(null),
            Math.max(0, Date.parse(pairing.expires_at) - Date.now()),
        );
        const hide = () => setPairing(null);
        window.addEventListener('pagehide', hide);
        return () => {
            clearTimeout(timer);
            window.removeEventListener('pagehide', hide);
        };
    }, [pairing]);

    async function connectOneClick(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setCompanionNotice('');
        setPairing(null);
        setPairingStep('creating');
        try {
            // Re-check companion silently in case user just started it.
            let activeCompanion = companion;
            if (!activeCompanion) {
                try {
                    activeCompanion = await companionRequest<CompanionHealth>('/v1/health', 'GET');
                    setCompanion(activeCompanion);
                } catch {
                    activeCompanion = null;
                }
            }

            const created = await deviceRequest('/api/v1/devices/pairings', 'POST', { name });
            if (!created) return;

            if (activeCompanion) {
                setPairingStep('confirming');
                await companionRequest(
                    '/v1/pair',
                    'POST',
                    { hub: window.location.origin, code: created.code },
                    120000,
                );
                setPairing(null);
                setPanel(null);
                setCompanionNotice('Device paired and heartbeat started.');
                await refreshCompanion();
                router.reload({ only: ['devices'] });
                return;
            }

            // Fallback when browser cannot reach loopback companion yet.
            setPairing(created);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Connection failed.');
        } finally {
            setBusy(false);
            setPairingStep('idle');
        }
    }

    async function runCompanionAction(action: 'start' | 'stop' | 'emergency-stop') {
        setCompanionBusy(true);
        setError('');
        setCompanionNotice('');
        try {
            const endpoint =
                action === 'start'
                    ? '/v1/monitor/start'
                    : action === 'stop'
                      ? '/v1/monitor/stop'
                      : '/v1/emergency-stop';
            await companionRequest(endpoint, 'POST', {});
            await refreshCompanion();
            router.reload({ only: ['devices'] });
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Companion action failed.');
        } finally {
            setCompanionBusy(false);
        }
    }

    async function revoke(id: string) {
        setBusy(true);
        setError('');
        try {
            await deviceRequest(`/api/v1/devices/${id}`, 'DELETE');
            router.reload({ only: ['devices'] });
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Revocation failed.');
        } finally {
            setBusy(false);
        }
    }

    const selected = devices.find((device) => device.id === panel);
    const visible = devices.filter((device) => showRevoked || !device.revoked_at);
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const pairUri =
        pairing && origin
            ? `personal-ai-os://pair?hub=${encodeURIComponent(origin)}&code=${encodeURIComponent(pairing.code)}`
            : null;

    return (
        <AppLayout
            title="Devices"
            toolbar={
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Advanced troubleshooting"
                                onClick={() => setTroubleshootingOpen(true)}
                            />
                        }
                    >
                        <HelpCircle className="size-4 text-muted-foreground" />
                    </TooltipTrigger>
                    <TooltipContent>CLI & troubleshooting</TooltipContent>
                </Tooltip>
            }
        >
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Devices</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Connect your computer with the lightweight companion so work runs locally.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" onClick={() => setPanel('setup')}>
                            Companion setup
                        </Button>
                        <Button size="sm" onClick={() => setPanel('connect')}>
                            <Plus className="size-4" />
                            Connect device
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card/60 px-4 py-3 text-sm">
                    <div className="flex items-center gap-3">
                        <Laptop className="size-4 shrink-0 text-muted-foreground" />
                        <div>
                            <div className="flex items-center gap-2">
                                <span className="font-medium">Local companion</span>
                                {companion ? (
                                    <Badge variant={companion.emergency_stop ? 'destructive' : 'secondary'}>
                                        {companion.emergency_stop
                                            ? 'Emergency stop'
                                            : companion.monitor_active
                                              ? 'Running'
                                              : 'Idle'}
                                    </Badge>
                                ) : (
                                    <Badge variant="outline">Not detected</Badge>
                                )}
                            </div>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {companion
                                    ? companion.enrolled
                                        ? `Enrolled · execution ${companion.execution_permission.replaceAll('_', ' ')}`
                                        : 'Ready to pair this computer'
                                    : 'Install once to pair and manage background connection from here.'}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Tooltip>
                            <TooltipTrigger
                                render={
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label="Refresh companion status"
                                        onClick={() => void refreshCompanion()}
                                    />
                                }
                            >
                                <RefreshCw className="size-3.5" />
                            </TooltipTrigger>
                            <TooltipContent>Check local companion</TooltipContent>
                        </Tooltip>
                        {companion && (
                            <>
                                {!companion.monitor_active ? (
                                    <Button
                                        size="xs"
                                        variant="outline"
                                        disabled={companionBusy || !companion.enrolled || companion.emergency_stop}
                                        onClick={() => void runCompanionAction('start')}
                                    >
                                        <Play className="size-3" />
                                        Start
                                    </Button>
                                ) : (
                                    <Button
                                        size="xs"
                                        variant="outline"
                                        disabled={companionBusy}
                                        onClick={() => void runCompanionAction('stop')}
                                    >
                                        <Square className="size-3" />
                                        Stop
                                    </Button>
                                )}
                                <Button
                                    size="xs"
                                    variant="destructive"
                                    disabled={companionBusy}
                                    onClick={() => void runCompanionAction('emergency-stop')}
                                >
                                    <ShieldAlert className="size-3" />
                                    Emergency stop
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {companionNotice && (
                    <p role="status" className="flex items-center gap-2 text-xs text-emerald-600 dark:text-emerald-400">
                        <CheckCircle2 className="size-3.5" />
                        {companionNotice}
                    </p>
                )}
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}

                <div className="flex items-center justify-between gap-3">
                    <span className="text-xs font-medium text-muted-foreground">
                        Paired computers ({visible.length})
                    </span>
                    <label className="flex items-center gap-2 text-xs text-muted-foreground">
                        <input
                            type="checkbox"
                            checked={showRevoked}
                            onChange={(event) => setShowRevoked(event.target.checked)}
                        />
                        Show revoked
                    </label>
                </div>

                {!visible.length ? (
                    <div className="py-12 text-center">
                        <Monitor className="mx-auto mb-3 size-7 text-muted-foreground" />
                        <p className="text-base font-medium">No computers connected yet</p>
                        <p className="mx-auto mt-1.5 max-w-md text-xs text-muted-foreground">
                            Install the companion once, then click Connect device to pair securely.
                        </p>
                    </div>
                ) : (
                    <div className="resource-list">
                        {visible.map((device) => (
                            <article key={device.id} className="resource-row">
                                <Monitor className="size-4 shrink-0 text-muted-foreground" />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-medium">{device.name}</h2>
                                        <Badge
                                            variant={
                                                device.availability === 'recent_heartbeat'
                                                    ? 'secondary'
                                                    : device.revoked_at
                                                      ? 'destructive'
                                                      : 'outline'
                                            }
                                        >
                                            {device.availability.replaceAll('_', ' ')}
                                        </Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Mode: {device.connector_mode.replaceAll('_', ' ')} · Execution:{' '}
                                        {device.execution_permission.replaceAll('_', ' ')}
                                    </p>
                                </div>
                                <Button variant="ghost" size="sm" onClick={() => setPanel(device.id)}>
                                    Details
                                    <ChevronRight className="size-3.5" />
                                </Button>
                            </article>
                        ))}
                    </div>
                )}
            </section>

            <Sheet
                open={panel !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPanel(null);
                        setPairing(null);
                    }
                }}
            >
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>
                            {panel === 'connect'
                                ? 'Connect device'
                                : panel === 'setup'
                                  ? 'Companion setup'
                                  : (selected?.name ?? 'Device details')}
                        </SheetTitle>
                        <SheetDescription>
                            {panel === 'connect'
                                ? 'Short-lived, single-use pairing with local confirmation.'
                                : panel === 'setup'
                                  ? 'One-time native companion installation for Linux and Windows.'
                                  : 'Connectivity, execution permissions, and provider observations.'}
                        </SheetDescription>
                    </SheetHeader>

                    <div className="space-y-5 px-5 pb-6">
                        {panel === 'connect' && (
                            <>
                                <form onSubmit={(event) => void connectOneClick(event)} className="space-y-3">
                                    <label className="block text-xs text-muted-foreground">
                                        Device name
                                        <Input
                                            className="mt-1"
                                            value={name}
                                            onChange={(event) => setName(event.target.value)}
                                            maxLength={100}
                                            required
                                        />
                                    </label>
                                    {passwordConfirmed ? (
                                        <Button size="sm" disabled={busy || !name.trim()}>
                                            {pairingStep === 'confirming'
                                                ? 'Confirm on your computer…'
                                                : pairingStep === 'creating'
                                                  ? 'Connecting…'
                                                  : 'Connect this device'}
                                        </Button>
                                    ) : (
                                        <div className="space-y-2 rounded-lg border bg-muted/40 p-3 text-xs">
                                            <p className="text-muted-foreground">
                                                Confirm your password once before pairing this computer.
                                            </p>
                                            <Link
                                                href="/devices/connect"
                                                className={buttonVariants({ variant: 'default', size: 'sm' })}
                                            >
                                                Confirm password to connect
                                            </Link>
                                        </div>
                                    )}
                                    {pairingStep === 'confirming' && (
                                        <p role="status" className="text-xs text-muted-foreground">
                                            Approve the local confirmation prompt on your desktop to
                                            complete pairing and start heartbeats.
                                        </p>
                                    )}
                                </form>

                                {pairing && (
                                    <div role="status" className="space-y-3 rounded-xl border bg-muted/50 p-3.5">
                                        <div className="flex items-center justify-between gap-2 text-xs">
                                            <span className="font-medium">Launch companion to finish</span>
                                            <span className="text-muted-foreground">
                                                Expires {new Date(pairing.expires_at).toLocaleTimeString()}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {pairUri && (
                                                <a
                                                    href={pairUri}
                                                    className={buttonVariants({
                                                        variant: 'default',
                                                        size: 'sm',
                                                    })}
                                                >
                                                    <ExternalLink className="size-3.5" />
                                                    Open Companion App
                                                </a>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => setPanel('setup')}
                                            >
                                                Install companion
                                            </Button>
                                        </div>
                                        <details className="text-xs text-muted-foreground">
                                            <summary className="cursor-pointer hover:text-foreground">
                                                Manual pairing code fallback
                                            </summary>
                                            <code className="mt-2 block break-all select-all rounded bg-background p-2 text-foreground">
                                                {pairing.code}
                                            </code>
                                        </details>
                                    </div>
                                )}
                                {error && (
                                    <div role="alert" className="space-y-1.5 text-xs text-destructive">
                                        <p>{error}</p>
                                        {error.toLowerCase().includes('confirm your password') && (
                                            <Link
                                                href="/devices/connect"
                                                className={buttonVariants({ variant: 'outline', size: 'xs' })}
                                            >
                                                Confirm password now
                                            </Link>
                                        )}
                                    </div>
                                )}
                            </>
                        )}

                        {panel === 'setup' && (
                            <div className="space-y-4 text-xs leading-relaxed">
                                <div className="space-y-2.5 rounded-xl border p-3.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="font-medium text-foreground">Linux (one-time install)</p>
                                        <a
                                            href="/devices/installer/linux"
                                            download
                                            className={buttonVariants({ variant: 'outline', size: 'xs' })}
                                        >
                                            Download .sh
                                        </a>
                                    </div>
                                    <p className="text-muted-foreground">
                                        Installs the native launcher, registers{' '}
                                        <code>personal-ai-os://</code>, and enables the background
                                        user service.
                                    </p>
                                    <code className="block break-all select-all rounded-lg bg-muted p-2.5 text-foreground">
                                        {installerCommand ||
                                            'sh connector/installers/install-linux.sh --autostart'}
                                    </code>
                                </div>
                                <div className="space-y-2 rounded-xl border p-3.5">
                                    <p className="font-medium text-foreground">Windows (foundation)</p>
                                    <p className="text-muted-foreground">
                                        Registers HKCU protocol handler, Windows Credential Manager storage,
                                        and optional Startup entry.
                                    </p>
                                    <code className="block break-all rounded-lg bg-muted p-2.5 text-foreground">
                                        powershell -ExecutionPolicy Bypass -File
                                        connector\installers\install-windows.ps1 -Autostart
                                    </code>
                                </div>
                                <div className="flex items-start gap-2 text-muted-foreground">
                                    <Info className="mt-0.5 size-3.5 shrink-0" />
                                    <span>
                                        Credentials never leave your device. Local execution stays disabled
                                        until explicitly authorized.
                                    </span>
                                </div>
                            </div>
                        )}

                        {selected && (
                            <div className="space-y-5">
                                <dl className="space-y-3 text-xs">
                                    {[
                                        ['Connection', selected.availability],
                                        ['Connector mode', selected.connector_mode],
                                        ['Execution permission', selected.execution_permission],
                                        ['Hermes', selected.hermes],
                                        ['Provider (last observed)', selected.provider],
                                        [
                                            'Last heartbeat',
                                            selected.last_seen_at ? `${selected.last_seen_at} UTC` : 'Never',
                                        ],
                                        [
                                            'Last report',
                                            selected.reported_at
                                                ? `${selected.reported_at} UTC`
                                                : 'Not received',
                                        ],
                                    ].map(([label, value]) => (
                                        <div key={label} className="flex justify-between gap-4 border-b pb-2">
                                            <dt className="text-muted-foreground">{label}</dt>
                                            <dd className="text-right font-medium capitalize">
                                                {value.replaceAll('_', ' ')}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                                {!selected.revoked_at && (
                                    <div className="space-y-2">
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            disabled={busy}
                                            onClick={() => void revoke(selected.id)}
                                        >
                                            Revoke device
                                        </Button>
                                        <p className="text-xs text-muted-foreground">
                                            Revocation immediately blocks hub access. Active tasks still
                                            require cancellation on the running device.
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </SheetContent>
            </Sheet>

            <Dialog open={troubleshootingOpen} onOpenChange={setTroubleshootingOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Advanced & troubleshooting CLI</DialogTitle>
                        <DialogDescription>
                            Manual connector commands for diagnostics or recovery when the companion UI
                            is unavailable.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 text-xs">
                        <div>
                            <p className="mb-1 font-medium">Start or inspect companion</p>
                            <code className="block break-all rounded-lg bg-muted p-2.5">
                                python3 -m connector.companion start && python3 -m connector.companion status
                            </code>
                        </div>
                        <div>
                            <p className="mb-1 font-medium">Manual onboarding fallback</p>
                            <code className="block break-all rounded-lg bg-muted p-2.5">
                                python3 -m connector.runtime onboard --hub {origin || 'https://agent-management-app.test'}
                            </code>
                        </div>
                        <div>
                            <p className="mb-1 font-medium">Emergency local stop</p>
                            <code className="block break-all rounded-lg bg-muted p-2.5">
                                python3 -m connector.companion emergency-stop
                            </code>
                        </div>
                        <p className="text-muted-foreground">
                            Full recovery and explicit single-task commands are documented in{' '}
                            <code>connector/OWNER_GUIDE.md</code>.
                        </p>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
