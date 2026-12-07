import { Head, Link, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import type { SharedProps } from '@/types';

interface AuthLayoutProps extends PropsWithChildren {
    title: string;
    heading: string;
    description: string;
}

export default function AuthLayout({
    title,
    heading,
    description,
    children,
}: AuthLayoutProps) {
    const { name } = usePage<SharedProps>().props;

    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-background px-4 py-10 sm:px-6">
                <div className="w-full max-w-md space-y-6">
                    <div className="text-center">
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 text-sm font-semibold tracking-tight text-foreground"
                        >
                            <span className="flex size-7 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                                <ShieldCheck className="size-4" aria-hidden="true" />
                            </span>
                            {name}
                        </Link>
                        <h1 className="mt-4 text-2xl font-semibold tracking-tight text-foreground">
                            {heading}
                        </h1>
                        <p className="mt-1.5 text-sm text-muted-foreground">{description}</p>
                    </div>

                    <Card className="shadow-sm">
                        <CardContent className="p-2 sm:p-4">{children}</CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
