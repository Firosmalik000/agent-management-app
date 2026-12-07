import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { SharedProps } from '@/types';

interface WelcomeProps {
    canRegister: boolean;
}

export default function Welcome({ canRegister }: WelcomeProps) {
    const { name, auth } = usePage<SharedProps>().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col justify-between bg-background px-4 py-6 sm:px-6 lg:px-8">
                <header className="mx-auto flex w-full max-w-4xl items-center justify-between">
                    <span className="inline-flex items-center gap-2 text-sm font-semibold tracking-tight text-foreground">
                        <span className="flex size-7 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                            <ShieldCheck className="size-4" aria-hidden="true" />
                        </span>
                        {name}
                    </span>

                    <nav aria-label="Authentication" className="flex items-center gap-2">
                        {auth.user ? (
                            <Button nativeButton={false} render={<Link href="/dashboard" />}>
                                Dashboard
                                <ArrowRight className="size-4" aria-hidden="true" />
                            </Button>
                        ) : (
                            <>
                                <Button
                                    variant="ghost"
                                    nativeButton={false}
                                    render={<Link href="/login" />}
                                >
                                    Log in
                                </Button>
                                {canRegister && (
                                    <Button nativeButton={false} render={<Link href="/register" />}>
                                        Register
                                    </Button>
                                )}
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto my-auto w-full max-w-4xl py-16">
                    <Card className="shadow-md">
                        <CardContent className="p-6 sm:p-10">
                            <Badge variant="secondary" className="gap-1.5">
                                <ShieldCheck className="size-3.5" aria-hidden="true" />
                                Laravel 13 · Inertia v3 · React 19 · shadcn/base-ui
                            </Badge>

                            <h1 className="mt-6 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                                Starter foundation is ready.
                            </h1>
                            <p className="mt-3 max-w-2xl text-base leading-relaxed text-muted-foreground">
                                Inertia React rendering, Fortify authentication, shadcn base-nova UI
                                primitives, and checkpoint governance are wired and verified.
                            </p>

                            <div className="mt-8 flex flex-wrap items-center gap-3">
                                {auth.user ? (
                                    <Button
                                        size="lg"
                                        nativeButton={false}
                                        render={<Link href="/dashboard" />}
                                    >
                                        Open Dashboard
                                        <ArrowRight className="size-4" aria-hidden="true" />
                                    </Button>
                                ) : (
                                    <>
                                        <Button
                                            size="lg"
                                            nativeButton={false}
                                            render={<Link href="/login" />}
                                        >
                                            Sign in
                                            <ArrowRight className="size-4" aria-hidden="true" />
                                        </Button>
                                        {canRegister && (
                                            <Button
                                                size="lg"
                                                variant="outline"
                                                nativeButton={false}
                                                render={<Link href="/register" />}
                                            >
                                                Create account
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </main>

                <footer className="mx-auto w-full max-w-4xl text-xs text-muted-foreground">
                    {name} · Local environment
                </footer>
            </div>
        </>
    );
}
