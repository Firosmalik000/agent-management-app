import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Link } from '@inertiajs/react';

type Task = { id: string; objective: string; status: string; result: string | null; updated_at: string };

export default function TaskResult({ task }: { task: Task }) {
    return <AppLayout title="Task result">
        <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 sm:p-6">
            <h1 className="text-2xl font-semibold">Task result</h1>
            <p className="text-sm text-muted-foreground">Status: {task.status} · Updated: {task.updated_at}</p>
            <Card><CardHeader><CardTitle>Objective</CardTitle></CardHeader>
                <CardContent className="whitespace-pre-wrap break-words">{task.objective}</CardContent></Card>
            <Card><CardHeader><CardTitle>Response</CardTitle></CardHeader>
                <CardContent className="whitespace-pre-wrap break-words">{task.result ?? 'No confirmed response yet. Do not retry an unknown execution automatically.'}</CardContent></Card>
            <Link href={`/tasks/${task.id}`} className="text-sm underline">Refresh status</Link>
        </div>
    </AppLayout>;
}
