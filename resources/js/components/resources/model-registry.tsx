import { router, useForm } from '@inertiajs/react';
import { Heart, Plus, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { RegisteredModel, ResourcePageProps } from '@/types/resources';
import { ResourceEmpty, ResourceSearch, ResourceShell, ResourceState } from './resource-shell';

function ModelForm({
    model,
    providers,
    onSaved,
}: Pick<ResourcePageProps, 'providers'> & {
    model?: RegisteredModel;
    onSaved: () => void;
}) {
    const form = useForm({
        name: model?.name ?? '',
        provider_id: model?.provider_id ?? providers[0]?.id ?? '',
        model_key: model?.model_key ?? '',
        capabilities: model?.capability_list ?? ['text'],
        context_budget: model?.context_budget ?? 8000,
        enabled: Boolean(model?.enabled ?? true),
    });

    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (model) {
                    form.patch(`/resources/models/${model.id}`, { onSuccess: onSaved });
                } else {
                    form.post('/resources/models', { onSuccess: onSaved });
                }
            }}
        >
            <FormField
                id="model-name"
                label="Display name"
                required
                maxLength={100}
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                error={form.errors.name}
            />
            <label className="block text-xs text-muted-foreground">
                Provider
                <select
                    disabled={model?.adapter_supported}
                    className="workspace-select"
                    value={form.data.provider_id}
                    onChange={(event) => form.setData('provider_id', event.target.value)}
                >
                    <option value="" disabled>
                        Choose a provider
                    </option>
                    {providers.map((provider) => (
                        <option key={provider.id} value={provider.id}>
                            {provider.name}
                        </option>
                    ))}
                </select>
            </label>
            <FormField
                id="model-key"
                label="Model identifier"
                required
                readOnly={model?.adapter_supported}
                maxLength={120}
                value={form.data.model_key}
                onChange={(event) => form.setData('model_key', event.target.value)}
                error={form.errors.model_key}
            />
            <fieldset>
                <legend className="mb-2 text-xs text-muted-foreground">Capabilities</legend>
                <div className="flex flex-wrap gap-3">
                    {['text', 'code', 'vision', 'files', 'audio', 'tools'].map((capability) => (
                        <label key={capability} className="flex items-center gap-1.5 text-xs">
                            <input
                                type="checkbox"
                                disabled={model?.adapter_supported}
                                checked={form.data.capabilities.includes(capability)}
                                onChange={(event) =>
                                    form.setData(
                                        'capabilities',
                                        event.target.checked
                                            ? [...form.data.capabilities, capability]
                                            : form.data.capabilities.filter((c) => c !== capability),
                                    )
                                }
                            />
                            {capability}
                        </label>
                    ))}
                </div>
            </fieldset>
            <FormField
                id="model-budget"
                label="Context budget (UTF-8 bytes)"
                type="number"
                min={512}
                max={8000}
                required
                value={form.data.context_budget}
                onChange={(event) => form.setData('context_budget', Number(event.target.value))}
                error={form.errors.context_budget}
            />
            <label className="flex items-center gap-2 text-xs">
                <input
                    type="checkbox"
                    checked={form.data.enabled}
                    onChange={(event) => form.setData('enabled', event.target.checked)}
                />
                Enabled
            </label>
            {Object.entries(form.errors)
                .filter(([key]) => !['name', 'model_key', 'context_budget'].includes(key))
                .map(([key, error]) => (
                    <p key={key} role="alert" className="text-xs text-destructive">
                        {error}
                    </p>
                ))}
            <Button size="sm" disabled={form.processing || !form.data.provider_id}>
                {form.processing ? 'Saving…' : model ? 'Save model' : 'Add model'}
            </Button>
        </form>
    );
}

export function ModelRegistry({ models, providers, poolSchemaReady = true }: ResourcePageProps) {
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [editor, setEditor] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    const filtered = models.filter(
        (model) =>
            `${model.name} ${model.provider_name} ${model.model_key} ${model.capability_list.join(' ')}`
                .toLowerCase()
                .includes(search.toLowerCase()) &&
            (filter === 'all' ||
                (filter === 'supported' ? model.adapter_supported : !model.enabled)),
    );

    return (
        <ResourceShell
            kind="models"
            discoverLabel="Discover models"
            poolSchemaReady={poolSchemaReady}
            action={
                <Button size="sm" disabled={!providers.length} onClick={() => setEditor('new')}>
                    <Plus className="size-4" />
                    Add model
                </Button>
            }
        >
            <div className="flex flex-wrap gap-3">
                <ResourceSearch
                    value={search}
                    onChange={setSearch}
                    placeholder="Search models, providers, or capabilities"
                />
                <select
                    aria-label="Filter models"
                    className="workspace-select !mt-0 !w-auto"
                    value={filter}
                    onChange={(event) => setFilter(event.target.value)}
                >
                    <option value="all">All models</option>
                    <option value="supported">Selectable execution</option>
                    <option value="disabled">Disabled</option>
                </select>
            </div>
            {filtered.length ? (
                <div className="resource-list">
                    {filtered.map((model) => (
                        <article key={model.id} className="resource-row">
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="font-medium">{model.name}</h2>
                                    {model.is_default && <Badge variant="secondary">Default</Badge>}
                                    <Badge variant={model.adapter_supported ? 'outline' : 'secondary'}>
                                        {model.execution_surface === 'hermes_codex_text'
                                            ? 'Hermes text'
                                            : model.execution_surface === 'codex_exec_cli'
                                              ? 'Codex CLI'
                                              : model.execution_surface === 'antigravity_cli'
                                                ? 'Antigravity CLI'
                                                : 'Catalog only'}
                                    </Badge>
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {model.provider_name} · {model.model_key} ·{' '}
                                    {model.capability_list.join(', ') || 'text'} ·{' '}
                                    {model.context_budget.toLocaleString()} bytes
                                    {model.reasoning_effort_list?.length
                                        ? ` · reasoning: ${model.reasoning_effort_list.join('/')}`
                                        : ''}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <ResourceState
                                    value={
                                        !model.enabled || !model.provider_enabled
                                            ? 'disabled'
                                            : model.availability
                                    }
                                />
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label={`Favorite ${model.name}`}
                                    disabled={saving}
                                    onClick={() =>
                                        router.post(
                                            `/resources/models/${model.id}/favorite`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () => setSaving(true),
                                                onFinish: () => setSaving(false),
                                            },
                                        )
                                    }
                                >
                                    <Heart
                                        className={`size-4 ${
                                            model.favorite ? 'fill-rose-500 text-rose-500' : ''
                                        }`}
                                    />
                                </Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label={`Set ${model.name} as default`}
                                    disabled={!model.selectable || model.is_default || saving}
                                    onClick={() =>
                                        router.post(
                                            `/resources/models/${model.id}/default`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () => setSaving(true),
                                                onFinish: () => setSaving(false),
                                            },
                                        )
                                    }
                                >
                                    <Star
                                        className={`size-4 ${
                                            model.is_default ? 'fill-primary text-primary' : ''
                                        }`}
                                    />
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Edit ${model.name}`}
                                    onClick={() => setEditor(model.id)}
                                >
                                    Edit
                                </Button>
                                {model.origin !== 'existing_adapter' && (
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        aria-label={`Remove ${model.name}`}
                                        disabled={saving}
                                        onClick={() =>
                                            router.delete(`/resources/models/${model.id}`, {
                                                preserveScroll: true,
                                                onStart: () => setSaving(true),
                                                onFinish: () => setSaving(false),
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
                    title={search || filter !== 'all' ? 'No matching models' : 'No models registered yet'}
                    description="Click Discover models to retrieve the real Codex catalog from your local companion."
                />
            )}
            <Sheet open={editor !== null} onOpenChange={(open) => !open && setEditor(null)}>
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>{editor === 'new' ? 'Add model' : 'Edit model'}</SheetTitle>
                        <SheetDescription>Model configuration and context limits.</SheetDescription>
                    </SheetHeader>
                    <div className="px-5 pb-6">
                        <ModelForm
                            key={editor}
                            model={models.find((model) => model.id === editor)}
                            providers={providers}
                            onSaved={() => setEditor(null)}
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </ResourceShell>
    );
}
