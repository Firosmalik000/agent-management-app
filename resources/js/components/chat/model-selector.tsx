import { Link, useForm } from '@inertiajs/react';
import { Check, ChevronDown, Heart, Info, Layers, Search, Settings2 } from 'lucide-react';
import { useState } from 'react';
import { ResourceState } from '@/components/resources/resource-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type { Combo, RegisteredModel } from '@/types/resources';

export function ModelSelector({
    models,
    combos = [],
    selectedId,
    selectedComboId = null,
    conversationId,
    onSelect,
    onSelectCombo,
    disabled,
}: {
    models: RegisteredModel[];
    combos?: Combo[];
    selectedId: string | null;
    selectedComboId?: string | null;
    conversationId?: string;
    onSelect: (id: string) => void;
    onSelectCombo?: (id: string | null) => void;
    disabled: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const update = useForm({ model_id: selectedId, combo_id: selectedComboId });

    const selectedModel = models.find((model) => model.id === selectedId);
    const selectedCombo = combos.find((combo) => combo.id === selectedComboId);
    const term = search.toLowerCase();
    const filteredModels = models.filter((model) =>
        `${model.name} ${model.provider_name} ${model.capability_list.join(' ')}`
            .toLowerCase()
            .includes(term),
    );
    const filteredCombos = combos.filter(
        (combo) => combo.enabled && `${combo.name} ${combo.strategy}`.toLowerCase().includes(term),
    );
    const favorites = filteredModels.filter((m) => m.favorite);
    const verified = filteredModels.filter((m) => !m.favorite);

    function chooseModel(id: string) {
        if (!conversationId) {
            onSelect(id);
            onSelectCombo?.(null);
            setOpen(false);
            return;
        }
        update.transform(() => ({ model_id: id, combo_id: null }));
        update.patch(`/chat/${conversationId}`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    function chooseCombo(id: string) {
        if (!conversationId) {
            onSelectCombo?.(id);
            setOpen(false);
            return;
        }
        update.transform(() => ({ combo_id: id, model_id: null }));
        update.patch(`/chat/${conversationId}`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    const triggerLabel = selectedCombo
        ? selectedCombo.name
        : selectedModel?.name ?? 'Codex (default)';

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-8 min-w-0 max-w-52 gap-1.5 rounded-lg px-2 text-xs font-normal text-muted-foreground hover:text-foreground"
                        aria-label="Select model"
                    />
                }
            >
                {selectedCombo && <Layers className="size-3 shrink-0 text-primary" />}
                <span className="truncate">{triggerLabel}</span>
                <ChevronDown className="size-3 shrink-0 opacity-70" />
            </PopoverTrigger>
            <PopoverContent side="top" align="start" className="w-84 max-w-[calc(100vw-2rem)] p-2.5">
                <div className="relative mb-2">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute left-2.5 top-2.5 size-3.5 text-muted-foreground"
                    />
                    <Input
                        autoFocus
                        aria-label="Search registered models"
                        placeholder="Search models or combos…"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="h-8 pl-8 text-xs"
                    />
                </div>
                <div className="max-h-64 space-y-2 overflow-y-auto">
                    {filteredCombos.length > 0 && (
                        <div>
                            <p className="px-2 pb-1 text-[10px] font-medium uppercase tracking-wider text-muted-foreground">
                                Combos
                            </p>
                            {filteredCombos.map((combo) => (
                                <button
                                    key={combo.id}
                                    type="button"
                                    disabled={disabled || update.processing}
                                    onClick={() => chooseCombo(combo.id)}
                                    className="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left hover:bg-muted"
                                >
                                    <Layers className="size-3.5 shrink-0 text-primary" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-xs font-medium">{combo.name}</p>
                                        <p className="truncate text-[11px] text-muted-foreground">
                                            {combo.strategy.replaceAll('_', ' ')} · reasoning:{' '}
                                            {combo.reasoning_effort || combo.reasoning_mode}
                                        </p>
                                    </div>
                                    {combo.id === selectedComboId && (
                                        <Check className="size-3.5 shrink-0 text-primary" />
                                    )}
                                </button>
                            ))}
                        </div>
                    )}

                    {[
                        { label: 'Favorites', items: favorites },
                        { label: favorites.length ? 'All models' : 'Models', items: verified },
                    ].map(
                        (group) =>
                            group.items.length > 0 && (
                                <div key={group.label}>
                                    <p className="px-2 pb-1 text-[10px] font-medium uppercase tracking-wider text-muted-foreground">
                                        {group.label}
                                    </p>
                                    {group.items.map((model) => (
                                        <button
                                            key={model.id}
                                            type="button"
                                            disabled={!model.selectable || disabled || update.processing}
                                            aria-pressed={!selectedComboId && model.id === selectedId}
                                            onClick={() => chooseModel(model.id)}
                                            className="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring disabled:opacity-50"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-1.5">
                                                    {model.favorite && (
                                                        <Heart className="size-3 fill-rose-500 text-rose-500" />
                                                    )}
                                                    <span className="truncate text-xs font-medium">
                                                        {model.name}
                                                    </span>
                                                    <ResourceState
                                                        value={
                                                            !model.enabled || !model.provider_enabled
                                                                ? 'disabled'
                                                                : model.availability
                                                        }
                                                    />
                                                </div>
                                                <p className="mt-0.5 truncate text-[11px] text-muted-foreground">
                                                    {model.provider_name}
                                                    {model.execution_surface === 'codex_exec_cli'
                                                        ? ' · Codex CLI'
                                                        : model.execution_surface === 'antigravity_cli'
                                                          ? ' · Antigravity CLI'
                                                          : model.execution_surface === 'hermes_codex_text'
                                                            ? ' · Hermes text'
                                                            : ''}
                                                    {!model.adapter_supported ? ' · catalog only' : ''}
                                                </p>
                                            </div>
                                            {!selectedComboId && model.id === selectedId && (
                                                <Check className="size-3.5 shrink-0 text-primary" />
                                            )}
                                        </button>
                                    ))}
                                </div>
                            ),
                    )}

                    {!filteredModels.length && !filteredCombos.length && (
                        <p className="px-2.5 py-3 text-xs text-muted-foreground">
                            {models.length
                                ? 'No matching models or combos.'
                                : 'No registered models yet. Default Codex text path is active.'}
                        </p>
                    )}
                </div>
                {update.errors.model_id && (
                    <p role="alert" className="mt-1.5 px-1 text-xs text-destructive">
                        {update.errors.model_id}
                    </p>
                )}
                <div className="mt-2 flex items-center justify-between border-t pt-2">
                    <div className="flex items-center gap-2">
                        <Link
                            href="/resources/models"
                            className="inline-flex items-center gap-1.5 rounded-md px-1.5 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <Settings2 className="size-3.5" />
                            Models
                        </Link>
                        <Link
                            href="/combos"
                            className="inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            Combos
                        </Link>
                    </div>
                    <Tooltip>
                        <TooltipTrigger
                            render={
                                <button
                                    type="button"
                                    aria-label="Model availability note"
                                    className="rounded-md p-1 text-muted-foreground hover:text-foreground"
                                />
                            }
                        >
                            <Info className="size-3.5" />
                        </TooltipTrigger>
                        <TooltipContent side="top" className="max-w-60">
                            Model and combo choices map directly to task execution policies with zero
                            paid fallback.
                        </TooltipContent>
                    </Tooltip>
                </div>
            </PopoverContent>
        </Popover>
    );
}
