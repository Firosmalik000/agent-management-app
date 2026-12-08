import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AppLayout from '@/layouts/app-layout';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export default function CreateTask({ submissionKey }: { submissionKey: string }) {
    const { data, setData, post, processing, errors } = useForm({ key: submissionKey, objective: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/tasks');
    }

    return <AppLayout title="New task">
        <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 sm:p-6">
            <h1 className="text-2xl font-semibold">New task</h1>
            <p className="text-sm text-muted-foreground">Submission queues a task only. Execution requires a separately authorized local connector; no automatic model call is started here.</p>
            <Card>
                <CardHeader><CardTitle>What would you like to do?</CardTitle></CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="space-y-4">
                        <FormField id="objective" label="Objective" required maxLength={2000}
                            value={data.objective} onChange={(event) => setData('objective', event.target.value)}
                            error={errors.objective} disabled={processing} />
                        {errors.key && <p role="alert" className="text-sm text-destructive">{errors.key}</p>}
                        <Button type="submit" disabled={processing || !data.objective.trim()}>
                            {processing ? 'Submitting…' : 'Queue task'}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    </AppLayout>;
}
