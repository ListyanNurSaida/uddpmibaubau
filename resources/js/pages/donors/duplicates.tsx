import EmptyState from '@/components/shared/empty-state';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';

interface DonorSummary {
    id: number;
    donor_number: string;
    name: string;
    birth_date: string | null;
    phone: string | null;
    blood_group_label: string | null;
    donation_count: number;
    created_at: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Pendonor', href: '/donors' },
    { title: 'Tinjau Duplikat', href: '/donors/duplicates' },
];

export default function Duplicates({ groups }: { groups: Array<{ key: string; reason: string; donors: DonorSummary[] }> }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tinjau Duplikat" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Kemungkinan Data Ganda"
                    description="Daftar pendonor dengan telepon sama atau nama & tanggal lahir sama. Tinjau sebelum menggabungkan; tidak semua kemiripan berarti orang yang sama."
                />
                {groups.length === 0 ? (
                    <EmptyState icon={CheckCircle2} title="Tidak ada kemungkinan duplikat" />
                ) : (
                    groups.map((group) => (
                        <section key={group.key} className="grid gap-3 rounded-xl border p-4">
                            <p className="text-sm font-medium">{group.reason}</p>
                            <div className="grid gap-2 md:grid-cols-2">
                                {group.donors.map((donor) => (
                                    <div key={donor.id} className="flex items-center justify-between gap-3 rounded-lg border p-3 text-sm">
                                        <div className="grid gap-0.5">
                                            <Link href={route('donors.show', donor.id)} className="font-medium hover:underline">
                                                {donor.name}
                                            </Link>
                                            <span className="text-muted-foreground text-xs">
                                                {donor.donor_number} · lahir {donor.birth_date ? formatDate(donor.birth_date) : '—'} ·{' '}
                                                {donor.phone ?? 'tanpa telepon'} · Gol. {donor.blood_group_label ?? '?'} · {donor.donation_count}×
                                                donasi
                                            </span>
                                        </div>
                                        {group.donors.length > 1 && (
                                            <Button size="sm" variant="outline" asChild>
                                                <Link
                                                    href={route('donors.merge', {
                                                        donor: donor.id,
                                                        with: group.donors.find((other) => other.id !== donor.id)?.id,
                                                    })}
                                                >
                                                    Jadikan utama
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </section>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
