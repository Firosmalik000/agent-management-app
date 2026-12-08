import { router, useForm } from '@inertiajs/react';
import { ArrowUpRight, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { AccountRegistry } from '@/components/resources/account-registry';
import { ModelRegistry } from '@/components/resources/model-registry';
import { ProviderForm } from '@/components/resources/provider-form';
import {
    ResourceEmpty,
    ResourceSearch,
    ResourceShell,
    ResourceState,
} from '@/components/resources/resource-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { ResourcePageProps } from '@/types/resources';

function ProviderRegistry({ kind, providers, catalog }: ResourcePageProps) {
    const [search, setSearch] = useState('');
    const [editor, setEditor] = useState<string | null>(null);
    const existing = useForm({});
    const filtered = providers.filter((provider) =>
        `${provider.name} ${provider.family}`.toLowerCase().includes(search.toLowerCase()),
    );

    return (
        <ResourceShell
            kind={kind}
            action={
                <Button size="sm" onClick={() => setEditor('new')}>
                    <Plus className="size-4" />
                    Add provider
                </Button>
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <ResourceSearch value={search} onChange={setSearch} placeholder="Search providers" />
                {!providers.some((provider) => provider.registry_key) && (
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={existing.processing}
                        onClick={() => existing.post('/resources/existing-adapter')}
                    >
                        Register Codex adapter
                        <ArrowUpRight className="size-3.5" />
                    </Button>
                )}
            </div>
            {filtered.length ? (
                <div className="resource-list">
                    {filtered.map((provider) => (
                        <article key={provider.id} className="resource-row">
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="font-medium">{provider.name}</h2>
                                    <Badge variant="outline">
                                        {catalog[provider.family]?.label ?? provider.family}
                                    </Badge>
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {provider.auth_methods
                                        .map((method) => method.replaceAll('_', ' '))
                                        .join(', ')}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="text-right">
                                    <ResourceState value={provider.connection} />
                                    <p>
                                        <ResourceState
                                            value={provider.enabled ? provider.support : 'disabled'}
                                        />
                                    </p>
                                </div>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Edit ${provider.name}`}
                                    onClick={() => setEditor(provider.id)}
                                >
                                    Edit
                                </Button>
                                {!provider.registry_key && (
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        aria-label={`Remove ${provider.name}`}
                                        onClick={() =>
                                            router.delete(`/resources/providers/${provider.id}`, {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        <Trash2 className="size-3.5 text-muted-foreground hover:text-destructive" />
                                    </Button>
                                )}
                            </div>
                        </article>
                    ))}
                </div>
            ) : (
                <ResourceEmpty
                    title={search ? 'No matching providers' : 'No providers configured yet'}
                    description="Click Discover local or register a provider to organize your accounts and models."
                />
            )}
            <Sheet open={editor !== null} onOpenChange={(open) => !open && setEditor(null)}>
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>{editor === 'new' ? 'Add provider' : 'Edit provider'}</SheetTitle>
                        <SheetDescription>
                            Provider metadata only; credentials stay local.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="px-5 pb-6">
                        <ProviderForm
                            key={editor}
                            provider={providers.find((provider) => provider.id === editor)}
                            catalog={catalog}
                            onSaved={() => setEditor(null)}
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </ResourceShell>
    );
}

export default function ResourceIndex(props: ResourcePageProps) {
    if (props.kind === 'models') return <ModelRegistry {...props} />;
    if (props.kind === 'accounts') return <AccountRegistry {...props} />;
    return <ProviderRegistry {...props} />;
}
