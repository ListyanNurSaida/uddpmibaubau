import { decisionTone } from '@/components/donor/eligibility-badge';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';

interface Answer {
    item_id: number;
    code: string;
    section: string;
    label: string;
    answer_type: string;
    unit: string | null;
    options: Record<string, string> | null;
    value: string | number | null;
    attention: boolean;
}

interface Props {
    screening: {
        id: number;
        screened_at: string;
        category: string;
        replacement_reference: string | null;
        location_type: string;
        location_name: string | null;
        answers: Answer[] | null;
        attention_count: number;
        decision: string;
        decision_reason: string | null;
        deferral_reason: string | null;
        follow_up: string | null;
        deferred_until: string | null;
        deferral_acknowledged: boolean;
        hospital: string | null;
        screener: string | null;
        donation: { id: number; donation_number: string } | null;
    };
    donor: { id: number; donor_number: string; name: string };
    labels: {
        categories: Record<string, string>;
        decisions: Record<string, string>;
        locations: Record<string, string>;
        sections: Record<string, string>;
    };
}

function display(answer: Answer): string {
    if (answer.value === null || answer.value === '') {
        return '—';
    }

    if (answer.answer_type === 'yes_no') {
        return answer.value === 'yes' ? 'Ya' : 'Tidak';
    }

    if (answer.answer_type === 'select') {
        return answer.options?.[String(answer.value)] ?? String(answer.value);
    }

    return `${answer.value}${answer.unit ? ` ${answer.unit}` : ''}`;
}

export default function ScreeningShow({ screening, donor, labels }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: donor.donor_number, href: `/donors/${donor.id}` },
        { title: 'Detail Skrining', href: `/screenings/${screening.id}` },
    ];
    const answers = screening.answers ?? [];
    const sections = Object.keys(labels.sections).filter((section) => answers.some((answer) => answer.section === section));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Detail Skrining" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title="Detail Skrining" description={`${donor.name} · ${formatDateTime(screening.screened_at)}`} />
                <p className="text-muted-foreground flex items-center gap-2 text-xs">
                    <Lock className="size-3.5" /> Data kesehatan pendonor — rahasia. Jangan dibagikan di luar keperluan pelayanan.
                </p>

                <div className="grid gap-3 rounded-xl border p-5 md:grid-cols-3">
                    <div className="grid gap-1">
                        <span className="text-muted-foreground text-xs">Keputusan</span>
                        <StatusBadge
                            label={labels.decisions[screening.decision] ?? screening.decision}
                            tone={decisionTone[screening.decision] ?? 'neutral'}
                            className="w-fit"
                        />
                        {screening.deferred_until && <span className="text-xs">sampai {formatDate(screening.deferred_until)}</span>}
                    </div>
                    <div className="grid gap-1 text-sm">
                        <span className="text-muted-foreground text-xs">Kunjungan</span>
                        <span>
                            {labels.categories[screening.category]}
                            {screening.hospital && ` — ${screening.hospital}`}
                            {screening.replacement_reference && ` (${screening.replacement_reference})`}
                        </span>
                        <span>
                            {labels.locations[screening.location_type]}
                            {screening.location_name && ` — ${screening.location_name}`}
                        </span>
                    </div>
                    <div className="grid gap-1 text-sm">
                        <span className="text-muted-foreground text-xs">Petugas</span>
                        <span>{screening.screener ?? '—'}</span>
                        {screening.donation && (
                            <Link href={route('donations.show', screening.donation.id)} className="font-mono text-xs underline">
                                {screening.donation.donation_number}
                            </Link>
                        )}
                    </div>
                    {(screening.decision_reason || screening.follow_up || screening.deferral_reason) && (
                        <div className="grid gap-2 border-t pt-3 text-sm md:col-span-3">
                            {screening.deferral_reason && (
                                <p>
                                    <span className="text-muted-foreground">Kategori alasan: </span>
                                    {screening.deferral_reason}
                                </p>
                            )}
                            {screening.decision_reason && (
                                <p>
                                    <span className="text-muted-foreground">Alasan/pertimbangan: </span>
                                    {screening.decision_reason}
                                </p>
                            )}
                            {screening.follow_up && (
                                <p>
                                    <span className="text-muted-foreground">Tindak lanjut: </span>
                                    {screening.follow_up}
                                </p>
                            )}
                            {screening.deferral_acknowledged && (
                                <p className="text-muted-foreground text-xs">Petugas mengonfirmasi status penangguhan sebelumnya.</p>
                            )}
                        </div>
                    )}
                </div>

                {answers.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Skrining ini tidak memiliki daftar pertanyaan (belum dikonfigurasi saat itu).</p>
                ) : (
                    sections.map((section) => (
                        <section key={section} className="overflow-hidden rounded-xl border">
                            <h2 className="bg-muted/50 px-4 py-2 text-sm font-semibold">{labels.sections[section]}</h2>
                            <dl className="divide-y">
                                {answers
                                    .filter((answer) => answer.section === section)
                                    .map((answer) => (
                                        <div key={answer.item_id} className="grid gap-1 px-4 py-2.5 text-sm md:grid-cols-[1fr_200px]">
                                            <dt>{answer.label}</dt>
                                            <dd className="flex items-center gap-2 font-medium">
                                                {display(answer)}
                                                {answer.attention && <StatusBadge label="Perhatian" tone="warning" />}
                                            </dd>
                                        </div>
                                    ))}
                            </dl>
                        </section>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
