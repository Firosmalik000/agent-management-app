import { AlertTriangle, RotateCw } from 'lucide-react';
import { Component, type ErrorInfo, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

const CHUNK_RELOAD_STORAGE_KEY = 'app:chunk-reload-attempted';

export function isChunkLoadError(error: unknown): boolean {
    if (!(error instanceof Error)) return false;
    const message = error.message.toLowerCase();
    return (
        message.includes('failed to fetch dynamically imported module') ||
        message.includes('importing a module script failed') ||
        message.includes('error loading dynamically imported module') ||
        message.includes('loading chunk') ||
        message.includes('unable to preload css')
    );
}

function reloadOnceForStaleChunk(): boolean {
    if (typeof window === 'undefined') return false;
    try {
        const target = `${window.location.pathname}${window.location.search}`;
        const raw = window.sessionStorage.getItem(CHUNK_RELOAD_STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw) as { target?: string; at?: number };
            if (
                parsed.target === target &&
                typeof parsed.at === 'number' &&
                Date.now() - parsed.at < 15_000
            ) {
                return false;
            }
        }
        window.sessionStorage.setItem(
            CHUNK_RELOAD_STORAGE_KEY,
            JSON.stringify({ target, at: Date.now() }),
        );
        window.location.reload();
        return true;
    } catch {
        return false;
    }
}

function ErrorRecoveryCard({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
    const chunkError = isChunkLoadError(error);
    const message =
        error instanceof Error && error.message.trim()
            ? error.message
            : 'An unexpected rendering error occurred.';

    return (
        <div
            role="alert"
            className="mx-auto my-6 max-w-lg rounded-xl border bg-card p-6 text-card-foreground shadow-xs"
        >
            <div className="flex items-start gap-3">
                <div className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-destructive/30 bg-destructive/10 text-destructive">
                    <AlertTriangle className="size-4" aria-hidden="true" />
                </div>
                <div className="min-w-0 flex-1 space-y-1.5">
                    <h2 className="text-sm font-semibold text-foreground">
                        {chunkError
                            ? 'This page was updated or failed to load'
                            : 'Unable to display this view'}
                    </h2>
                    <p className="text-xs leading-relaxed text-muted-foreground break-words">
                        {chunkError
                            ? 'Reload the page to fetch the latest application assets.'
                            : message}
                    </p>
                </div>
            </div>
            <div className="mt-4 flex flex-wrap items-center justify-end gap-2">
                {onRetry && !chunkError && (
                    <Button variant="outline" size="sm" onClick={onRetry}>
                        Try again
                    </Button>
                )}
                <Button size="sm" className="gap-1.5" onClick={() => window.location.reload()}>
                    <RotateCw className="size-3.5" aria-hidden="true" />
                    Reload page
                </Button>
            </div>
        </div>
    );
}

type AppErrorBoundaryProps = {
    children: ReactNode;
    resetKey?: string;
    fallback?: ReactNode;
};

type AppErrorBoundaryState = {
    error: Error | null;
    lastResetKey?: string;
};

export class AppErrorBoundary extends Component<AppErrorBoundaryProps, AppErrorBoundaryState> {
    state: AppErrorBoundaryState = {
        error: null,
        lastResetKey: this.props.resetKey,
    };

    static getDerivedStateFromProps(
        props: AppErrorBoundaryProps,
        state: AppErrorBoundaryState,
    ): Partial<AppErrorBoundaryState> | null {
        if (state.error && props.resetKey !== state.lastResetKey) {
            return { error: null, lastResetKey: props.resetKey };
        }
        if (props.resetKey !== state.lastResetKey) {
            return { lastResetKey: props.resetKey };
        }
        return null;
    }

    static getDerivedStateFromError(error: Error): Partial<AppErrorBoundaryState> {
        return { error };
    }

    componentDidCatch(error: Error, _info: ErrorInfo) {
        if (isChunkLoadError(error)) {
            reloadOnceForStaleChunk();
        }
    }

    handleReset = () => {
        this.setState({ error: null });
    };

    render() {
        if (this.state.error) {
            if (this.props.fallback) return this.props.fallback;
            return <ErrorRecoveryCard error={this.state.error} onRetry={this.handleReset} />;
        }
        return this.props.children;
    }
}
