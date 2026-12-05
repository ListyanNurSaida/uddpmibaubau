import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Ban, HeartPulse, LoaderCircle, Printer } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

interface ValueLabel {
    value: string;
    label: string;
}

interface Observation {
    id: number;
    observed_at: string;
    has_reaction: boolean;
    reactions: string[];
    other_reaction: string | null;
    onset: string | null;
    severity: string | null;
    severity_label: string | null;
    actions_taken: string | null;
    outcome: string | null;
    follow_up: string | null;
    notes: string | null;
    observer: string | null;
}

interface Props {
    donation: {
        id: number;
        donation_number: string;
        bag_number: string;
        status: string;
        status_label: string;
        category_label: string;
        location_label: string;
        location_name: string | null;
        volume_ml: number | null;
        incomplete_reason: string | null;
        notes: string | null;
        started_at: string;
        ended_at: string | null;
        duration_minutes: number | null;
        voided_at: string | null;
        voided_by: string | null;
        void_reason: string | null;
        bag_type: string | null;
        collector: string | null;
        recorded_by: string | null;
        hospital: string | null;
        screening_id: number;
        screened_at: string | null;
        bag_barcode: string;
        donation_barcode: string;
    };
    donor: { id: number; donor_number: string; name: string; gender: string; blood_group_label: string | null };
    observations: Observation[] | null;
    reactionOptions: { types: ValueLabel[]; onsets: ValueLabel[]; severities: ValueLabel[]; outcomes: ValueLabel[] };
    can: { void: boolean; print: boolean; observe: boolean; viewReactions: boolean; viewScreening: boolean };
}

const statusTone: Record<string, 'success' | 'warning' | 'neutral'> = { completed: 'success', incomplete: 'warning', voided: 'neutral' };
const severityTone: Record<string, 'info' | 'warning' | 'danger'> = { mild: 'info', moderate: 'warning', severe: 'danger' };

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm">{children || '—'}</dd>
        </div>
    );
}

export default function DonationShow({ donation, donor, observations, reactionOptions, can }: Props) {
    const [voiding, setVoiding] = useState(false);
    const [copies, setCopies] = useState(3);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pengambilan Darah', href: '/donations' },
        { title: donation.donation_number, href: `/donations/${donation.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={donation.donation_number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Donasi ${donation.donation_number}`}
                    description={`${donor.name} (${donor.donor_number}) · Gol. ${donor.blood_group_label ?? '?'}`}
                    actions={
                        <>
                            {can.void && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setVoiding(true)}>
                                    <Ban /> Batalkan
                                </Button>
                            )}
                            <Button variant="outline" asChild>
                                <Link href={route('donors.show', donor.id)}>Profil pendonor</Link>
                            </Button>
                        </>
                    }
                />

                {donation.status === 'voided' && (
                    <div className="rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                        Dibatalkan {donation.voided_at && formatDateTime(donation.voided_at)} oleh {donation.voided_by ?? '—'}. Alasan:{' '}
                        {donation.void_reason}. Nomor kantong tidak dapat dipakai ulang.
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <dl className="grid content-start gap-4 rounded-xl border p-5 md:grid-cols-3">
                        <Info label="Status">
                            <StatusBadge label={donation.status_label} tone={statusTone[donation.status] ?? 'neutral'} />
                        </Info>
                        <Info label="Kategori">
                            {donation.category_label}
                            {donation.hospital && <span className="text-muted-foreground block text-xs">untuk {donation.hospital}</span>}
                        </Info>
                        <Info label="Jenis kantong">{donation.bag_type}</Info>
                        <Info label="Mulai">{formatDateTime(donation.started_at)}</Info>
                        <Info label="Selesai">
                            {donation.ended_at ? `${formatDateTime(donation.ended_at)} (${donation.duration_minutes} menit)` : null}
                        </Info>
                        <Info label="Volume">{donation.volume_ml ? `${donation.volume_ml} ml` : null}</Info>
                        <Info label="Lokasi">{[donation.location_label, donation.location_name].filter(Boolean).join(' — ')}</Info>
                        <Info label="Petugas pengambil">{donation.collector}</Info>
                        <Info label="Dicatat oleh">{donation.recorded_by}</Info>
                        {donation.incomplete_reason && (
                            <div className="md:col-span-3">
                                <Info label="Alasan tidak tuntas">{donation.incomplete_reason}</Info>
                            </div>
                        )}
                        {donation.notes && (
                            <div className="md:col-span-3">
                                <Info label="Catatan">{donation.notes}</Info>
                            </div>
                        )}
                        {can.viewScreening && donation.screened_at && (
                            <div className="md:col-span-3">
                                <Link href={route('screenings.show', donation.screening_id)} className="text-primary text-sm underline">
                                    Skrining {formatDateTime(donation.screened_at)}
                                </Link>
                            </div>
                        )}
                    </dl>

                    <div className="grid content-start gap-3 rounded-xl border p-5">
                        <div className="grid justify-items-center gap-1">
                            <img src={donation.bag_barcode} alt={`Barcode kantong ${donation.bag_number}`} className="max-w-full" />
                            <span className="text-muted-foreground text-xs">Nomor kantong</span>
                        </div>
                        <div className="grid justify-items-center gap-1">
                            <img src={donation.donation_barcode} alt={`Barcode donasi ${donation.donation_number}`} className="max-w-full" />
                            <span className="text-muted-foreground text-xs">Nomor donasi</span>
                        </div>
                        {can.print && (
                            <div className="flex items-end gap-2">
                                <div className="grid flex-1 gap-1">
                                    <Label htmlFor="copies">Jumlah label</Label>
                                    <Input
                                        id="copies"
                                        type="number"
                                        min={1}
                                        max={8}
                                        value={copies}
                                        onChange={(e) => setCopies(Number(e.target.value))}
                                    />
                                </div>
                                <Button asChild>
                                    <a href={route('donations.label', { donation: donation.id, copies })} target="_blank" rel="noopener">
                                        <Printer /> Cetak Label
                                    </a>
                                </Button>
                            </div>
                        )}
                    </div>
                </div>

                {can.viewReactions && observations !== null && (
                    <section className="grid gap-4">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <HeartPulse className="size-4" /> Observasi pascadonor & reaksi
                        </h2>
                        {observations.length === 0 && <p className="text-muted-foreground text-sm">Belum ada catatan observasi.</p>}
                        {observations.map((observation) => (
                            <article key={observation.id} className="grid gap-2 rounded-xl border p-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">{formatDateTime(observation.observed_at)}</span>
                                    {observation.has_reaction ? (
                                        <>
                                            <StatusBadge
                                                label={observation.severity_label ?? 'Reaksi'}
                                                tone={severityTone[observation.severity ?? ''] ?? 'warning'}
                                            />
                                            <span>{observation.reactions.join(', ')}</span>
                                            {observation.other_reaction && (
                                                <span className="text-muted-foreground">({observation.other_reaction})</span>
                                            )}
                                        </>
                                    ) : (
                                        <StatusBadge label="Tidak ada reaksi" tone="success" />
                                    )}
                                    {observation.observer && <span className="text-muted-foreground text-xs">oleh {observation.observer}</span>}
                                </div>
                                {observation.onset && <p className="text-muted-foreground">Waktu muncul: {observation.onset}</p>}
                                {observation.actions_taken && <p>Tindakan: {observation.actions_taken}</p>}
                                {observation.outcome && <p>Kondisi akhir: {observation.outcome}</p>}
                                {observation.follow_up && <p>Tindak lanjut: {observation.follow_up}</p>}
                                {observation.notes && <p className="text-muted-foreground">{observation.notes}</p>}
                            </article>
                        ))}
                        {can.observe && <ObservationForm donationId={donation.id} options={reactionOptions} />}
                    </section>
                )}
            </div>

            <ConfirmDialog
                open={voiding}
                onOpenChange={setVoiding}
                title="Batalkan catatan pengambilan darah?"
                description="Gunakan hanya bila data salah input. Catatan tetap tersimpan sebagai dibatalkan dan nomor kantong tidak dipakai ulang."
                confirmLabel="Batalkan Donasi"
                destructive
                requireReason
                onConfirm={(reason) =>
                    router.post(route('donations.void', donation.id), { reason }, { preserveScroll: true, onFinish: () => setVoiding(false) })
                }
            />
        </AppLayout>
    );
}

function ObservationForm({ donationId, options }: { donationId: number; options: Props['reactionOptions'] }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        has_reaction: false as boolean,
        reactions: [] as string[],
        other_reaction: '',
        onset: '',
        severity: '',
        actions_taken: '',
        outcome: '',
        follow_up: '',
        notes: '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('donations.observations.store', donationId), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-xl border p-5">
            <h3 className="font-medium">Tambah catatan observasi</h3>
            <div className="flex gap-2">
                <Button type="button" variant={!data.has_reaction ? 'default' : 'outline'} onClick={() => setData('has_reaction', false)}>
                    Tidak ada reaksi
                </Button>
                <Button type="button" variant={data.has_reaction ? 'default' : 'outline'} onClick={() => setData('has_reaction', true)}>
                    Ada reaksi
                </Button>
            </div>
            {data.has_reaction && (
                <>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Jenis reaksi *</legend>
                        <div className="flex flex-wrap gap-4">
                            {options.types.map((type) => (
                                <label key={type.value} className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={data.reactions.includes(type.value)}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'reactions',
                                                checked === true
                                                    ? [...data.reactions, type.value]
                                                    : data.reactions.filter((value) => value !== type.value),
                                            )
                                        }
                                    />
                                    {type.label}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.reactions ?? errorFor('reactions.0')} />
                    </fieldset>
                    {data.reactions.includes('OTHER') && (
                        <div className="grid gap-2">
                            <Label htmlFor="other_reaction">Reaksi lainnya *</Label>
                            <Input id="other_reaction" value={data.other_reaction} onChange={(e) => setData('other_reaction', e.target.value)} />
                            <InputError message={errors.other_reaction} />
                        </div>
                    )}
                    <div className="grid gap-4 md:grid-cols-3">
                        {(
                            [
                                ['onset', 'Waktu muncul *', options.onsets],
                                ['severity', 'Tingkat keparahan *', options.severities],
                                ['outcome', 'Kondisi akhir *', options.outcomes],
                            ] as const
                        ).map(([key, label, list]) => (
                            <div key={key} className="grid gap-2">
                                <Label htmlFor={key}>{label}</Label>
                                <NativeSelect id={key} value={data[key]} onChange={(e) => setData(key, e.target.value)}>
                                    <option value="">Pilih…</option>
                                    {list.map((item) => (
                                        <option key={item.value} value={item.value}>
                                            {item.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <InputError message={errors[key]} />
                            </div>
                        ))}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="actions_taken">Tindakan yang diberikan *</Label>
                        <Textarea id="actions_taken" value={data.actions_taken} onChange={(e) => setData('actions_taken', e.target.value)} rows={2} />
                        <InputError message={errors.actions_taken} />
                    </div>
                </>
            )}
            <div className="grid gap-4 md:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="follow_up">Tindak lanjut</Label>
                    <Input id="follow_up" value={data.follow_up} onChange={(e) => setData('follow_up', e.target.value)} />
                    <InputError message={errors.follow_up} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="obs_notes">Catatan</Label>
                    <Input id="obs_notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    <InputError message={errors.notes} />
                </div>
            </div>
            <InputError message={errors.has_reaction ?? (!data.has_reaction ? errors.reactions : undefined)} />
            <div className="flex justify-end">
                <Button type="submit" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />}
                    Simpan Observasi
                </Button>
            </div>
        </form>
    );
}
