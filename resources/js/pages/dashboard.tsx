import { usePage } from '@inertiajs/react';
import { Mail, ShieldCheck, UserCheck } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { SummaryCard } from '@/components/summary-card';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { SharedProps } from '@/types';

export default function Dashboard() {
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user;

    return (
        <AppLayout title="Dashboard">
            <div className="flex flex-col">
                <PageHeader
                    title="Dashboard"
                    description={user ? `Signed in as ${user.email}` : undefined}
                    showCreate={false}
                />

                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <SummaryCard
                        title="Account"
                        value={user?.name ?? '-'}
                        icon={<UserCheck />}
                        description="Authenticated session active"
                    />
                    <SummaryCard
                        title="Email"
                        value={
                            <StatusBadge
                                isActive={Boolean(user?.email_verified_at)}
                                activeLabel="Verified"
                                inactiveLabel="Unverified"
                            />
                        }
                        icon={<Mail />}
                        description={user?.email}
                    />
                    <SummaryCard
                        title="Two-Factor Auth"
                        value={
                            <StatusBadge
                                isActive={Boolean(user?.two_factor_enabled)}
                                activeLabel="Enabled"
                                inactiveLabel="Disabled"
                            />
                        }
                        icon={<ShieldCheck />}
                        description="Fortify 2FA protection"
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Workspace Blueprint</CardTitle>
                    </CardHeader>
                    <CardContent className="text-sm text-muted-foreground">
                        Starter layout, semantic tokens, sidebar shell, and Inertia server
                        boundaries are ready for domain modules.
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
