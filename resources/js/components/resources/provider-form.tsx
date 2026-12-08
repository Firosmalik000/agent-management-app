import { useForm } from '@inertiajs/react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import type { Provider, ResourcePageProps } from '@/types/resources';
export function ProviderForm({ provider, catalog, onSaved }: { provider?: Provider; catalog: ResourcePageProps['catalog']; onSaved: () => void }) {
    const form = useForm({ name: provider?.name ?? '', family: provider?.family ?? 'custom', enabled: Boolean(provider?.enabled ?? true) });
    return <form className="space-y-5" onSubmit={e => { e.preventDefault(); const options = { onSuccess: onSaved }; if (provider) form.patch(`/resources/providers/${provider.id}`, options); else form.post('/resources/providers', options); }}>
        <FormField id="provider-name" label="Provider name" required maxLength={100} value={form.data.name} onChange={e => form.setData('name', e.target.value)} error={form.errors.name} />
        <label className="block text-sm">Integration family<select className="workspace-select" value={form.data.family} onChange={e => form.setData('family', e.target.value)}>{Object.entries(catalog).map(([key, value]) => <option key={key} value={key}>{value.label}</option>)}</select></label>
        <p className="text-xs leading-5 text-muted-foreground">{catalog[form.data.family]?.contract}</p>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.enabled} onChange={e => form.setData('enabled', e.target.checked)} />Enabled in registry</label>
        <p className="text-xs text-muted-foreground">Registration does not authenticate this provider or enable its execution. No keys, passwords or tokens belong here.</p>
        {Object.entries(form.errors).filter(([key]) => key !== 'name').map(([key, error]) => <p key={key} role="alert" className="text-xs text-destructive">{error}</p>)}
        <Button disabled={form.processing}>{form.processing ? 'Saving…' : provider ? 'Save provider' : 'Add provider'}</Button>
    </form>;
}
