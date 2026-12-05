import EligibilityBadge, { decisionTone } from '@/components/donor/eligibility-badge';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import EmptyState from '@/components/shared/empty-state';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ClipboardCheck, Combine, Droplet, Pencil, Printer, Stethoscope, Trash2 } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { type DonorOptions } from './index';

interface Donor {
    id: number;
    donor_number: string;
    name: string;
    gender: 'L' | 'P';
    identity_type: string | null;
    identity_number: string | null;
    birth_place: string | null;
    birth_date: string | null;
    age: number | null;
    blood_group_label: string | null;
    blood_group_confirmed: boolean;
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    occupation: string | null;
    default_category: string;
    contact_consent: boolean;
    notes: string | null;
    is_active: boolean;
    donation_count: number;
    eligibility: string;
    deferred_until: string | null;
    last_donation_at: string | null;
    last_screened_at: string | null;
    created_at: string | null;
    barcode: string;
}

interface Screening {
    id: number;
    screened_at: string;
    category: string;
    decision: string;
    decision_label: string;
    deferred_until: string | null;
    hospital: string | null;
    location: string;
    screener: string | null;
    donation: { id: number; donation_number: string } | null;
    attention_count: number | null;
    decision_reason: string | null;
    follow_up: string | null;
    can_collect: boolean;
}

interface Donation {
    id: number;
    donation_number: string;
    bag_number: string;
    status: string;
    volume_ml: number | null;
    category: string;
    started_at: string;
    bag_type: string | null;
    collector: string | null;
    location: string;
    reaction_count: number | null;
}

interface Props {
    donor: Donor;
    screenings: Screening[];
    donations: Donation[];
    activeDeferral: boolean;
    duplicates: Array<{ id: number; donor_number: string; name: string; reasons: string[] }>;
    options: DonorOptions;
    can: { update: boolean; delete: boolean; merge: boolean; screen: boolean; collect: boolean; viewHealth: boolean; viewDonations: boolean };
}

type Tab = 'donations' | 'screenings' | 'profile';

const statusTone: Record<string, 'success' | 'warning' | 'neutral'> = { completed: 'success', incomplete: 'warning', voided: 'neutral' };
const statusLabel: Record<string, string> = { completed: 'Selesai', incomplete: 'Tidak tuntas', voided: 'Dibatalkan' };

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm">{children || '—'}</dd>
        </div>
    );
}

export default function DonorShow({ donor, screenings, donations, activeDeferral, duplicates, options, can }: Props) {
    const [tab, setTab] = useState<Tab>('donations');
    const [deleting, setDeleting] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: donor.donor_number, href: `/donors/${donor.id}` },
    ];
    const label = (list: Array<{ value: string; label: string }>, value: string | null) => list.find((item) => item.value === value)?.label ?? value;
    const pendingCollection = screenings.find((screening) => screening.can_collect);

    const tabs: Array<{ key: Tab; label: string; count?: number }> = [
        { key: 'donations', label: 'Riwayat Donasi', count: donations.length },
        { key: 'screenings', label: 'Skrining & Penangguhan', count: screenings.length },
        { key: 'profile', label: 'Profil' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={donor.name} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={donor.name}
                    description={`${donor.donor_number} · ${donor.gender === 'P' ? 'Perempuan' : 'Laki-laki'}${donor.age !== null ? `, ${donor.age} tahun` : ''}`}
                    actions={
                        <>
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={route('donors.edit', donor.id)}>
                                        <Pencil /> Ubah
                                    </Link>
                                </Button>
                            )}
                            {can.merge && (
                                <Button variant="outline" asChild>
                                    <Link href={route('donors.merge', donor.id)}>
                                        <Combine /> Gabungkan
                                    </Link>
                                </Button>
                            )}
                            {can.delete && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setDeleting(true)}>
                                    <Trash2 /> Hapus
                                </Button>
                            )}
                            {can.screen && (
                                <Button asChild>
                                    <Link href={route('screenings.create', donor.id)}>
                                        <Stethoscope /> Skrining Baru
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                {!donor.is_active && <StatusBadge label="Data pendonor nonaktif" tone="neutral" className="w-fit" />}

                {activeDeferral && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p>
                            {donor.eligibility === 'permanently_deferred'
                                ? 'Pendonor dinyatakan tidak layak pada skrining terakhir.'
                                : `Pendonor dalam masa penangguhan sampai ${formatDate(donor.deferred_until)}.`}{' '}
                            Skrining baru memerlukan konfirmasi petugas.
                        </p>
                    </div>
                )}

                {pendingCollection && can.collect && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                        <p className="flex items-center gap-2">
                            <ClipboardCheck className="size-4" /> Skrining {formatDateTime(pendingCollection.screened_at)} layak donor dan belum ada
                            pengambilan darah.
                        </p>
                        <Button size="sm" asChild>
                            <Link href={route('donations.create', pendingCollection.id)}>
                                <Droplet /> Catat Pengambilan
                            </Link>
                        </Button>
                    </div>
                )}

                {duplicates.length > 0 && (
                    <div className="grid gap-2 rounded-xl border p-4 text-sm">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4 text-amber-600" /> Kemungkinan data ganda
                        </p>
                        <ul className="grid gap-1">
                            {duplicates.map((item) => (
                                <li key={item.id} className="flex flex-wrap items-center gap-2">
                                    <Link href={route('donors.show', item.id)} className="underline">
                                        {item.name} ({item.donor_number})
                                    </Link>
                                    <span className="text-muted-foreground">{item.reasons.join(', ')}</span>
                                    <Link
                                        href={route('donors.merge', { donor: donor.id, with: item.id })}
                                        className="text-primary text-xs font-medium underline"
                                    >
                                        Tinjau & gabungkan
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="grid gap-4 md:grid-cols-4">
                    <div className="flex flex-col items-center justify-center rounded-xl border p-4">
                        <span className="text-primary text-4xl font-bold">{donor.blood_group_label ?? '?'}</span>
                        <span className="text-muted-foreground text-xs">
                            {donor.blood_group_confirmed ? 'Terkonfirmasi lab' : 'Belum terkonfirmasi lab'}
                        </span>
                    </div>
                    <div className="grid content-center gap-2 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Kelayakan</span>
                        <EligibilityBadge status={donor.eligibility} deferredUntil={donor.deferred_until} />
                        <span className="text-muted-foreground text-xs">
                            Skrining terakhir: {donor.last_screened_at ? formatDate(donor.last_screened_at) : '—'}
                        </span>
                    </div>
                    <div className="grid content-center gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Donasi berhasil</span>
                        <span className="text-2xl font-semibold">{donor.donation_count}×</span>
                        <span className="text-muted-foreground text-xs">
                            Terakhir: {donor.last_donation_at ? formatDate(donor.last_donation_at) : '—'}
                        </span>
                    </div>
                    <div className="flex flex-col items-center justify-center gap-2 rounded-xl border p-3">
                        <img src={donor.barcode} alt={`Barcode ${donor.donor_number}`} className="h-16 max-w-full" />
                        <Button size="sm" variant="ghost" onClick={() => window.print()} className="print:hidden">
                            <Printer /> Cetak
                        </Button>
                    </div>
                </div>

                <div className="flex gap-1 border-b print:hidden">
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => setTab(item.key)}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm',
                                tab === item.key
                                    ? 'border-primary text-primary font-medium'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                            {item.count !== undefined && <span className="text-muted-foreground ml-1.5 text-xs">({item.count})</span>}
                        </button>
                    ))}
                </div>

                {tab === 'donations' &&
                    (donations.length === 0 ? (
                        <EmptyState icon={Droplet} title="Belum ada riwayat donasi" />
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Tanggal</th>
                                        <th className="px-4 py-3 font-medium">No. Donasi / Kantong</th>
                                        <th className="px-4 py-3 font-medium">Kategori</th>
                                        <th className="px-4 py-3 font-medium">Kantong & Volume</th>
                                        <th className="px-4 py-3 font-medium">Lokasi & Petugas</th>
                                        <th className="px-4 py-3 font-medium">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {donations.map((donation) => (
                                        <tr key={donation.id}>
                                            <td className="px-4 py-3 whitespace-nowrap">{formatDateTime(donation.started_at)}</td>
                                            <td className="px-4 py-3">
                                                {can.viewDonations ? (
                                                    <Link href={route('donations.show', donation.id)} className="font-mono text-xs hover:underline">
                                                        {donation.donation_number}
                                                        <br />
                                                        {donation.bag_number}
                                                    </Link>
                                                ) : (
                                                    <span className="font-mono text-xs">{donation.donation_number}</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">{donation.category}</td>
                                            <td className="px-4 py-3">
                                                {donation.bag_type ?? '—'}
                                                {donation.volume_ml && <span className="text-muted-foreground"> · {donation.volume_ml} ml</span>}
                                            </td>
                                            <td className="px-4 py-3">
                                                {donation.location}
                                                {donation.collector && (
                                                    <span className="text-muted-foreground block text-xs">{donation.collector}</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    <StatusBadge
                                                        label={statusLabel[donation.status] ?? donation.status}
                                                        tone={statusTone[donation.status] ?? 'neutral'}
                                                    />
                                                    {!!donation.reaction_count && (
                                                        <StatusBadge label={`${donation.reaction_count} reaksi`} tone="warning" />
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ))}

                {tab === 'screenings' &&
                    (screenings.length === 0 ? (
                        <EmptyState icon={Stethoscope} title="Belum ada skrining" />
                    ) : (
                        <div className="grid gap-3">
                            {!can.viewHealth && (
                                <p className="text-muted-foreground text-xs">Alasan dan jawaban skrining hanya terlihat oleh petugas berwenang.</p>
                            )}
                            {screenings.map((screening) => (
                                <article key={screening.id} className="grid gap-2 rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">{formatDateTime(screening.screened_at)}</span>
                                            <StatusBadge label={screening.decision_label} tone={decisionTone[screening.decision] ?? 'neutral'} />
                                            {screening.deferred_until && (
                                                <span className="text-muted-foreground text-xs">s.d. {formatDate(screening.deferred_until)}</span>
                                            )}
                                            {!!screening.attention_count && (
                                                <StatusBadge label={`${screening.attention_count} perlu perhatian`} tone="info" />
                                            )}
                                        </div>
                                        <div className="flex gap-2">
                                            {screening.donation && can.viewDonations && (
                                                <Link href={route('donations.show', screening.donation.id)} className="font-mono text-xs underline">
                                                    {screening.donation.donation_number}
                                                </Link>
                                            )}
                                            {can.viewHealth && (
                                                <Link
                                                    href={route('screenings.show', screening.id)}
                                                    className="text-primary text-xs font-medium underline"
                                                >
                                                    Lihat detail
                                                </Link>
                                            )}
                                        </div>
                                    </div>
                                    <p className="text-muted-foreground text-sm">
                                        {screening.category}
                                        {screening.hospital && ` untuk ${screening.hospital}`} · {screening.location}
                                        {screening.screener && ` · oleh ${screening.screener}`}
                                    </p>
                                    {screening.decision_reason && (
                                        <p className="text-sm">
                                            <span className="text-muted-foreground">Alasan: </span>
                                            {screening.decision_reason}
                                        </p>
                                    )}
                                    {screening.follow_up && (
                                        <p className="text-sm">
                                            <span className="text-muted-foreground">Tindak lanjut: </span>
                                            {screening.follow_up}
                                        </p>
                                    )}
                                </article>
                            ))}
                        </div>
                    ))}

                {tab === 'profile' && (
                    <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                        <Info label="Identitas">
                            {donor.identity_number ? `${label(options.identity_types, donor.identity_type)} ${donor.identity_number}` : null}
                        </Info>
                        <Info label="Tempat, tanggal lahir">
                            {[donor.birth_place, donor.birth_date ? formatDate(donor.birth_date) : null].filter(Boolean).join(', ')}
                        </Info>
                        <Info label="Kategori bawaan">{label(options.categories, donor.default_category)}</Info>
                        <Info label="Telepon">{donor.phone}</Info>
                        <Info label="Email">{donor.email}</Info>
                        <Info label="Bersedia dihubungi">{donor.contact_consent ? 'Ya' : 'Tidak'}</Info>
                        <Info label="Alamat">{[donor.address, donor.city].filter(Boolean).join(', ')}</Info>
                        <Info label="Pekerjaan">{donor.occupation}</Info>
                        <Info label="Terdaftar">{donor.created_at ? formatDateTime(donor.created_at) : null}</Info>
                        <div className="md:col-span-3">
                            <Info label="Catatan">{donor.notes}</Info>
                        </div>
                    </dl>
                )}
            </div>

            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={`Hapus ${donor.name}?`}
                description="Hanya data tanpa riwayat skrining/donasi yang dapat dihapus (diarsipkan)."
                confirmLabel="Hapus"
                destructive
                onConfirm={() => router.delete(route('donors.destroy', donor.id))}
            />
        </AppLayout>
    );
}
