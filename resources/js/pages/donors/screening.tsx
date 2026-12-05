import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Info, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useMemo } from 'react';
import { type DonorOptions, type ValueLabel } from './index';

export interface ScreeningItemDef {
    id: number;
    code: string;
    section: string;
    label: string;
    help_text: string | null;
    answer_type: 'yes_no' | 'number' | 'text' | 'select';
    options: Record<string, string> | null;
    unit: string | null;
    attention_answer: string | null;
    attention_below: number | null;
    attention_above: number | null;
    is_required: boolean;
    sop_reference: string | null;
}

interface Props {
    donor: {
        id: number;
        donor_number: string;
        name: string;
        gender: string;
        age: number | null;
        default_category: string;
        blood_group_label: string | null;
        donation_count: number;
        eligibility_status: string;
        deferred_until: string | null;
        last_donation_at: string | null;
        days_since_last_donation: number | null;
        last_decision_reason: string | null;
    };
    activeDeferral: boolean;
    items: ScreeningItemDef[];
    sections: Record<string, string>;
    hospitals: Array<{ id: number; name: string }>;
    deferralReasons: Array<{ code: string; name: string; attributes: { sop_reference?: string } | null }>;
    options: DonorOptions & { decisions: ValueLabel[] };
}

export function needsAttention(item: ScreeningItemDef, value: string | undefined): boolean {
    if (value === undefined || value === '') {
        return false;
    }

    if (item.answer_type === 'yes_no' || item.answer_type === 'select') {
        return item.attention_answer !== null && value === item.attention_answer;
    }

    if (item.answer_type === 'number') {
        const number = Number(value);

        return (
            !Number.isNaN(number) &&
            ((item.attention_below !== null && number < item.attention_below) || (item.attention_above !== null && number > item.attention_above))
        );
    }

    return false;
}

const decisionStyles: Record<string, string> = {
    eligible: 'peer-checked:border-emerald-500 peer-checked:bg-emerald-50 dark:peer-checked:bg-emerald-950',
    temporarily_deferred: 'peer-checked:border-amber-500 peer-checked:bg-amber-50 dark:peer-checked:bg-amber-950',
    permanently_deferred: 'peer-checked:border-red-500 peer-checked:bg-red-50 dark:peer-checked:bg-red-950',
};

export default function ScreeningForm({ donor, activeDeferral, items, sections, hospitals, deferralReasons, options }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: donor.donor_number, href: `/donors/${donor.id}` },
        { title: 'Skrining', href: `/donors/${donor.id}/screenings/create` },
    ];

    const { data, setData, post, processing, errors } = useForm({
        category: donor.default_category,
        hospital_id: '',
        replacement_reference: '',
        location_type: 'in_house',
        location_name: '',
        answers: {} as Record<number, string>,
        decision: '',
        deferral_reason_code: '',
        decision_reason: '',
        deferred_until: '',
        follow_up: '',
        deferral_acknowledged: false as boolean,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const grouped = useMemo(
        () =>
            Object.keys(sections)
                .map((section) => ({ section, items: items.filter((item) => item.section === section) }))
                .filter((group) => group.items.length > 0),
        [items, sections],
    );
    const attentionCount = items.filter((item) => needsAttention(item, data.answers[item.id])).length;
    const deferring = data.decision !== '' && data.decision !== 'eligible';

    const setAnswer = (id: number, value: string) => setData('answers', { ...data.answers, [id]: value });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('screenings.store', donor.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Skrining ${donor.name}`} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Skrining & Anamnesis"
                    description={`${donor.name} · ${donor.donor_number} · ${donor.gender === 'P' ? 'P' : 'L'}${donor.age !== null ? `, ${donor.age} th` : ''} · Gol. ${donor.blood_group_label ?? '?'}`}
                />

                <div className="flex flex-wrap gap-3 text-sm">
                    <span className="bg-muted rounded-lg px-3 py-1.5">Donasi ke-{donor.donation_count + 1}</span>
                    <span className="bg-muted rounded-lg px-3 py-1.5">
                        Donasi terakhir:{' '}
                        {donor.last_donation_at
                            ? `${formatDate(donor.last_donation_at)} (${donor.days_since_last_donation} hari lalu)`
                            : 'belum pernah'}
                    </span>
                </div>

                {activeDeferral && (
                    <div className="grid gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4" />
                            {donor.eligibility_status === 'permanently_deferred'
                                ? 'Skrining terakhir: tidak layak.'
                                : `Masih dalam penangguhan sampai ${formatDate(donor.deferred_until)}.`}
                        </p>
                        {donor.last_decision_reason && <p>Alasan sebelumnya: {donor.last_decision_reason}</p>}
                        <label className="flex items-center gap-3">
                            <Checkbox
                                checked={data.deferral_acknowledged}
                                onCheckedChange={(checked) => setData('deferral_acknowledged', checked === true)}
                            />
                            Saya telah meninjau status ini dan tetap melanjutkan skrining.
                        </label>
                        <InputError message={errors.deferral_acknowledged} />
                    </div>
                )}

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Kunjungan</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Kategori donor</Label>
                            <div className="flex gap-2">
                                {options.categories.map((item) => (
                                    <Button
                                        key={item.value}
                                        type="button"
                                        variant={data.category === item.value ? 'default' : 'outline'}
                                        onClick={() => setData('category', item.value)}
                                        className="flex-1"
                                    >
                                        {item.label}
                                    </Button>
                                ))}
                            </div>
                            <InputError message={errors.category} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="location_type">Lokasi</Label>
                            <NativeSelect id="location_type" value={data.location_type} onChange={(e) => setData('location_type', e.target.value)}>
                                {options.location_types.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {data.category === 'replacement' && (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="hospital_id">Rumah sakit peminta</Label>
                                    <NativeSelect id="hospital_id" value={data.hospital_id} onChange={(e) => setData('hospital_id', e.target.value)}>
                                        <option value="">Pilih…</option>
                                        {hospitals.map((hospital) => (
                                            <option key={hospital.id} value={hospital.id}>
                                                {hospital.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={errors.hospital_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="replacement_reference">No. formulir/permintaan (opsional)</Label>
                                    <Input
                                        id="replacement_reference"
                                        value={data.replacement_reference}
                                        onChange={(e) => setData('replacement_reference', e.target.value)}
                                    />
                                    <p className="text-muted-foreground text-xs">Jangan menulis nama atau diagnosis pasien.</p>
                                </div>
                            </>
                        )}
                        {data.location_type !== 'in_house' && (
                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="location_name">Nama lokasi/kegiatan</Label>
                                <Input
                                    id="location_name"
                                    value={data.location_name}
                                    onChange={(e) => setData('location_name', e.target.value)}
                                    placeholder="mis. Donor darah Kantor Wali Kota"
                                />
                                <InputError message={errors.location_name} />
                            </div>
                        )}
                    </div>
                </section>

                {items.length === 0 ? (
                    <div className="flex items-start gap-3 rounded-xl border border-dashed p-5 text-sm">
                        <Info className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                        <p>
                            Daftar pertanyaan skrining belum dikonfigurasi. Admin dapat menambahkannya sesuai SOP di{' '}
                            <strong>Pengaturan → Pengaturan Skrining</strong>. Keputusan tetap dapat dicatat beserta alasannya.
                        </p>
                    </div>
                ) : (
                    grouped.map((group) => (
                        <section key={group.section} className="grid gap-4 rounded-xl border p-5">
                            <h2 className="font-semibold">{sections[group.section]}</h2>
                            <div className="divide-y">
                                {group.items.map((item) => {
                                    const value = data.answers[item.id] ?? '';
                                    const attention = needsAttention(item, value);
                                    const inputId = `answer-${item.id}`;

                                    return (
                                        <div
                                            key={item.id}
                                            className={cn(
                                                'grid gap-2 py-3 md:grid-cols-[1fr_260px] md:items-center',
                                                attention && '-mx-2 rounded-lg bg-amber-50/60 px-2 dark:bg-amber-950/30',
                                            )}
                                        >
                                            <div>
                                                <label htmlFor={inputId} className="text-sm font-medium">
                                                    {item.label}
                                                    {item.is_required && <span className="text-destructive"> *</span>}
                                                </label>
                                                {item.help_text && <p className="text-muted-foreground text-xs">{item.help_text}</p>}
                                                {attention && <StatusBadge label="Perlu perhatian petugas" tone="warning" className="mt-1" />}
                                                <InputError message={errorFor(`answers.${item.id}`)} />
                                            </div>
                                            <div>
                                                {item.answer_type === 'yes_no' && (
                                                    <div className="flex gap-2">
                                                        {[
                                                            ['yes', 'Ya'],
                                                            ['no', 'Tidak'],
                                                        ].map(([option, text]) => (
                                                            <Button
                                                                key={option}
                                                                id={option === 'yes' ? inputId : undefined}
                                                                type="button"
                                                                variant={value === option ? 'default' : 'outline'}
                                                                className="flex-1"
                                                                onClick={() => setAnswer(item.id, option)}
                                                            >
                                                                {text}
                                                            </Button>
                                                        ))}
                                                    </div>
                                                )}
                                                {item.answer_type === 'number' && (
                                                    <div className="flex items-center gap-2">
                                                        <Input
                                                            id={inputId}
                                                            type="number"
                                                            step="any"
                                                            inputMode="decimal"
                                                            value={value}
                                                            onChange={(e) => setAnswer(item.id, e.target.value)}
                                                        />
                                                        {item.unit && (
                                                            <span className="text-muted-foreground text-sm whitespace-nowrap">{item.unit}</span>
                                                        )}
                                                    </div>
                                                )}
                                                {item.answer_type === 'select' && (
                                                    <NativeSelect id={inputId} value={value} onChange={(e) => setAnswer(item.id, e.target.value)}>
                                                        <option value="">Pilih…</option>
                                                        {Object.entries(item.options ?? {}).map(([option, text]) => (
                                                            <option key={option} value={option}>
                                                                {text}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                )}
                                                {item.answer_type === 'text' && (
                                                    <Input id={inputId} value={value} onChange={(e) => setAnswer(item.id, e.target.value)} />
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    ))
                )}

                <section className="grid gap-4 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Keputusan petugas</h2>
                        <p className="text-muted-foreground text-sm">
                            Sistem tidak menetapkan kelayakan. Tanda "perlu perhatian" hanya membantu peninjauan sesuai SOP.
                            {attentionCount > 0 && (
                                <strong className="text-amber-700 dark:text-amber-300"> {attentionCount} jawaban perlu perhatian.</strong>
                            )}
                        </p>
                    </div>
                    <div className="grid gap-3 md:grid-cols-3">
                        {options.decisions.map((item) => (
                            <label key={item.value} className="cursor-pointer">
                                <input
                                    type="radio"
                                    name="decision"
                                    value={item.value}
                                    checked={data.decision === item.value}
                                    onChange={() => setData('decision', item.value)}
                                    className="peer sr-only"
                                />
                                <span
                                    className={cn(
                                        'flex h-full items-center justify-center rounded-lg border-2 p-4 text-center font-medium transition-colors',
                                        decisionStyles[item.value],
                                    )}
                                >
                                    {item.label}
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError message={errors.decision} />

                    {deferring && deferralReasons.length > 0 && (
                        <div className="grid gap-2">
                            <Label htmlFor="deferral_reason_code">Kategori alasan (sesuai SOP)</Label>
                            <NativeSelect
                                id="deferral_reason_code"
                                value={data.deferral_reason_code}
                                onChange={(e) => setData('deferral_reason_code', e.target.value)}
                            >
                                <option value="">Pilih…</option>
                                {deferralReasons.map((reason) => (
                                    <option key={reason.code} value={reason.code}>
                                        {reason.name}
                                        {reason.attributes?.sop_reference ? ` (${reason.attributes.sop_reference})` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}

                    {(deferring || attentionCount > 0) && (
                        <div className="grid gap-2">
                            <Label htmlFor="decision_reason">
                                {deferring ? 'Alasan keputusan *' : 'Pertimbangan petugas atas jawaban yang perlu perhatian *'}
                            </Label>
                            <Textarea
                                id="decision_reason"
                                value={data.decision_reason}
                                onChange={(e) => setData('decision_reason', e.target.value)}
                                rows={3}
                            />
                            <InputError message={errors.decision_reason} />
                        </div>
                    )}

                    {data.decision === 'temporarily_deferred' && (
                        <div className="grid gap-2 md:max-w-xs">
                            <Label htmlFor="deferred_until">Ditangguhkan sampai *</Label>
                            <Input
                                id="deferred_until"
                                type="date"
                                value={data.deferred_until}
                                onChange={(e) => setData('deferred_until', e.target.value)}
                            />
                            <InputError message={errors.deferred_until} />
                        </div>
                    )}

                    {deferring && (
                        <div className="grid gap-2">
                            <Label htmlFor="follow_up">Tindak lanjut / edukasi kepada pendonor *</Label>
                            <Textarea id="follow_up" value={data.follow_up} onChange={(e) => setData('follow_up', e.target.value)} rows={2} />
                            <InputError message={errors.follow_up} />
                        </div>
                    )}
                </section>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" asChild>
                        <Link href={route('donors.show', donor.id)}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing || data.decision === ''}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Hasil Skrining
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
