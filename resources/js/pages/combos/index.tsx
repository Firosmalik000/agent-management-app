import { router, useForm } from '@inertiajs/react';
import { Copy, Layers, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';
import type { Account, Combo, RegisteredModel } from '@/types/resources';

interface ComboTemplate {
    template_key: string;
    name: string;
    description: string;
    strategy: string;
    reasoning_mode: string;
    required_capabilities: string[];
    cost_policy: string;
}

function ComboForm({
    combo,
    template,
    models,
    accounts,
    onSaved,
}: {
    combo?: Combo;
    template?: ComboTemplate;
    models: RegisteredModel[];
    accounts: Account[];
    onSaved: () => void;
}) {
    const form = useForm({
        name: combo?.name ?? template?.name ?? '',
        template_key: combo?.template_key ?? template?.template_key ?? 'custom',
        description: combo?.description ?? template?.description ?? '',
        strategy: combo?.strategy ?? template?.strategy ?? 'availability',
        primary_model_id: combo?.primary_model_id ?? '',
        fallback_model_ids: combo?.fallback_model_ids ?? ([] as string[]),
        account_id: combo?.account_id ?? '',
        reasoning_mode: combo?.reasoning_mode ?? template?.reasoning_mode ?? 'auto',
        reasoning_effort: combo?.reasoning_effort ?? '',
        required_capabilities: combo?.required_capabilities ?? template?.required_capabilities ?? ['text'],
        cost_policy: combo?.cost_policy ?? template?.cost_policy ?? 'zero_paid_fallback',
        context_budget: combo?.context_budget ?? 8000,
        enabled: Boolean(combo?.enabled ?? true),
    });

    const selectableModels = models.filter((m) => m.adapter_supported);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (combo) {
            form.patch(`/combos/${combo.id}`, { onSuccess: onSaved });
        } else {
            form.post('/combos', { onSuccess: onSaved });
        }
    }

    return (
        <form onSubmit={submit} className="space-y-4 text-xs">
            <FormField
                id="combo-name"
                label="Combo name"
                required
                maxLength={120}
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                error={form.errors.name}
            />
            <label className="block text-muted-foreground">
                Description
                <textarea
                    className="mt-1 min-h-16 w-full rounded-md border bg-background p-2.5 text-sm text-foreground outline-none focus:border-ring"
                    maxLength={500}
                    value={form.data.description}
                    onChange={(event) => form.setData('description', event.target.value)}
                />
            </label>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label className="block text-muted-foreground">
                    Routing strategy
                    <select
                        className="workspace-select"
                        value={form.data.strategy}
                        onChange={(event) => form.setData('strategy', event.target.value)}
                    >
                        <option value="availability">Availability-aware</option>
                        <option value="adaptive">Adaptive (evidence)</option>
                        <option value="ordered_priority">Ordered priority</option>
                        <option value="capability">Capability-based</option>
                        <option value="quality">Quality-first</option>
                        <option value="efficiency">Efficiency-first</option>
                        <option value="explicit">Explicit pinned</option>
                    </select>
                </label>
                <label className="block text-muted-foreground">
                    Cost policy
                    <select
                        className="workspace-select"
                        value={form.data.cost_policy}
                        onChange={(event) => form.setData('cost_policy', event.target.value)}
                    >
                        <option value="zero_paid_fallback">Zero paid fallback</option>
                        <option value="local_only">Local models only</option>
                    </select>
                </label>
            </div>
            <label className="block text-muted-foreground">
                Primary verified model
                <select
                    className="workspace-select"
                    value={form.data.primary_model_id}
                    onChange={(event) => form.setData('primary_model_id', event.target.value)}
                >
                    <option value="">Auto-select from verified pool</option>
                    {selectableModels.map((model) => (
                        <option key={model.id} value={model.id}>
                            {model.name} ({model.provider_name})
                        </option>
                    ))}
                </select>
            </label>
            {selectableModels.length > 1 && (
                <fieldset>
                    <legend className="mb-1.5 text-muted-foreground">Ordered fallback routes</legend>
                    <div className="space-y-1.5 rounded-lg border p-2.5">
                        {selectableModels
                            .filter((m) => m.id !== form.data.primary_model_id)
                            .map((model) => (
                                <label key={model.id} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.fallback_model_ids.includes(model.id)}
                                        onChange={(event) =>
                                            form.setData(
                                                'fallback_model_ids',
                                                event.target.checked
                                                    ? [...form.data.fallback_model_ids, model.id]
                                                    : form.data.fallback_model_ids.filter(
                                                          (id) => id !== model.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>
                                        {model.name} · {model.provider_name}
                                    </span>
                                </label>
                            ))}
                    </div>
                </fieldset>
            )}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label className="block text-muted-foreground">
                    Reasoning mode
                    <select
                        className="workspace-select"
                        value={form.data.reasoning_mode}
                        onChange={(event) => form.setData('reasoning_mode', event.target.value)}
                    >
                        <option value="auto">Automatic</option>
                        <option value="economy">Economy</option>
                        <option value="quality">Quality-focused</option>
                        <option value="manual">Manual effort</option>
                    </select>
                </label>
                <label className="block text-muted-foreground">
                    Preferred effort
                    <select
                        className="workspace-select"
                        value={form.data.reasoning_effort}
                        onChange={(event) => form.setData('reasoning_effort', event.target.value)}
                    >
                        <option value="">Automatic</option>
                        <option value="low">Low</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                        <option value="xhigh">XHigh</option>
                        <option value="max">Max</option>
                    </select>
                </label>
            </div>
            {accounts.length > 0 && (
                <label className="block text-muted-foreground">
                    Preferred account (optional)
                    <select
                        className="workspace-select"
                        value={form.data.account_id}
                        onChange={(event) => form.setData('account_id', event.target.value)}
                    >
                        <option value="">Use active default</option>
                        {accounts.map((acc) => (
                            <option key={acc.id} value={acc.id}>
                                {acc.email || acc.label} ({acc.provider_name})
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <label className="flex items-center gap-2">
                <input
                    type="checkbox"
                    checked={form.data.enabled}
                    onChange={(event) => form.setData('enabled', event.target.checked)}
                />
                Enabled
            </label>
            {Object.values(form.errors).map((err) => (
                <p key={err} role="alert" className="text-destructive">
                    {err}
                </p>
            ))}
            <Button size="sm" disabled={form.processing || !form.data.name.trim()}>
                {form.processing ? 'Saving…' : combo ? 'Save combo' : 'Create combo'}
            </Button>
        </form>
    );
}

export default function CombosIndex({
    combos,
    templates,
    models,
    accounts,
    combosSchemaReady = true,
}: {
    combos: Combo[];
    templates: ComboTemplate[];
    models: RegisteredModel[];
    accounts: Account[];
    combosSchemaReady?: boolean;
}) {
    const [sheet, setSheet] = useState<{ combo?: Combo; template?: ComboTemplate } | null>(null);

    return (
        <AppLayout title="Combos">
            <section className="resource-workspace">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1>Model combos</h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">
                            Reusable routing profiles with ordered fallback and reasoning rules.
                        </p>
                    </div>
                    <Button size="sm" onClick={() => setSheet({})}>
                        <Plus className="size-4" />
                        New combo
                    </Button>
                </div>

                {!combosSchemaReady && (
                    <p role="status" className="rounded-lg border bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        Combos persistence awaits local database migration approval.
                    </p>
                )}

                {combos.length ? (
                    <div className="resource-list">
                        {combos.map((combo) => (
                            <article key={combo.id} className="resource-row">
                                <Layers className="size-4 shrink-0 text-muted-foreground" />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-medium">{combo.name}</h2>
                                        <Badge variant={combo.enabled ? 'secondary' : 'outline'}>
                                            {combo.enabled ? 'Active' : 'Disabled'}
                                        </Badge>
                                        <Badge variant="outline">{combo.strategy.replaceAll('_', ' ')}</Badge>
                                        <Badge variant="outline">
                                            reasoning: {combo.reasoning_effort || combo.reasoning_mode}
                                        </Badge>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {combo.description || 'Custom routing profile'} ·{' '}
                                        {combo.fallback_model_ids.length} fallback route(s)
                                    </p>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        aria-label={`Duplicate ${combo.name}`}
                                        onClick={() =>
                                            router.post(`/combos/${combo.id}/duplicate`, {}, { preserveScroll: true })
                                        }
                                    >
                                        <Copy className="size-3.5" />
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => setSheet({ combo })}>
                                        Edit
                                    </Button>
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        aria-label={`Delete ${combo.name}`}
                                        onClick={() =>
                                            router.delete(`/combos/${combo.id}`, { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-3.5 text-muted-foreground hover:text-destructive" />
                                    </Button>
                                </div>
                            </article>
                        ))}
                    </div>
                ) : (
                    <div className="py-6 text-center text-xs text-muted-foreground">
                        No combos created yet. Pick a template below to create one in one click.
                    </div>
                )}

                <div className="space-y-3">
                    <h2 className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                        Starter templates
                    </h2>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {templates.map((template) => (
                            <button
                                key={template.template_key}
                                type="button"
                                onClick={() => setSheet({ template })}
                                className="flex flex-col items-start rounded-xl border bg-card/60 p-3.5 text-left transition-colors hover:border-ring hover:bg-card"
                            >
                                <span className="text-sm font-medium">{template.name}</span>
                                <span className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                    {template.description}
                                </span>
                                <span className="mt-2.5 text-[11px] text-primary">Use template →</span>
                            </button>
                        ))}
                    </div>
                </div>
            </section>

            <Sheet open={sheet !== null} onOpenChange={(open) => !open && setSheet(null)}>
                <SheetContent className="overflow-y-auto data-[side=right]:w-full data-[side=right]:sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>{sheet?.combo ? 'Edit combo' : 'Create combo'}</SheetTitle>
                        <SheetDescription>
                            Uses verified pool routes only; zero paid fallback.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="px-5 pb-6">
                        {sheet && (
                            <ComboForm
                                key={sheet.combo?.id ?? sheet.template?.template_key ?? 'new'}
                                combo={sheet.combo}
                                template={sheet.template}
                                models={models}
                                accounts={accounts}
                                onSaved={() => setSheet(null)}
                            />
                        )}
                    </div>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
