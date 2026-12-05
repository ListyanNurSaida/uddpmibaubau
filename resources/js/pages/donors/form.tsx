import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useEffect, useState } from 'react';
import { type DonorOptions } from './index';

interface DonorData {
    id: number;
    donor_number: string;
    identity_type: string | null;
    identity_number: string | null;
    name: string;
    gender: string;
    birth_place: string | null;
    birth_date: string | null;
    blood_group: string | null;
    rhesus: string | null;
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
}

interface Candidate {
    id: number;
    donor_number: string;
    name: string;
    birth_date: string | null;
    reasons: string[];
}

function Field({
    label,
    htmlFor,
    error,
    required,
    hint,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    required?: boolean;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={htmlFor}>
                {label}
                {required && <span className="text-destructive"> *</span>}
            </Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export default function DonorForm({ donor, options }: { donor: DonorData | null; options: DonorOptions }) {
    const editing = donor !== null;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: editing ? donor.donor_number : 'Pendonor Baru', href: editing ? `/donors/${donor.id}/edit` : '/donors/create' },
    ];

    const { data, setData, post, put, processing, errors } = useForm({
        identity_type: donor?.identity_type ?? 'nik',
        identity_number: donor?.identity_number ?? '',
        name: donor?.name ?? '',
        gender: donor?.gender ?? '',
        birth_place: donor?.birth_place ?? '',
        birth_date: donor?.birth_date ?? '',
        blood_group: donor?.blood_group ?? '',
        rhesus: donor?.rhesus ?? '',
        phone: donor?.phone ?? '',
        email: donor?.email ?? '',
        address: donor?.address ?? '',
        city: donor?.city ?? '',
        occupation: donor?.occupation ?? '',
        default_category: donor?.default_category ?? 'voluntary',
        contact_consent: (donor?.contact_consent ?? false) as boolean,
        notes: donor?.notes ?? '',
        is_active: donor?.is_active ?? true,
        confirm_not_duplicate: false as boolean,
    });

    const [candidates, setCandidates] = useState<Candidate[]>([]);

    // Cek kemungkinan duplikat saat identitas utama diisi (tidak memblokir; server tetap memeriksa).
    useEffect(() => {
        const ready =
            data.identity_number.length >= 6 || data.phone.replace(/\D/g, '').length >= 8 || (data.name.length >= 3 && data.birth_date !== '');

        if (!ready) {
            setCandidates([]);
            return;
        }

        const timer = window.setTimeout(() => {
            const params = new URLSearchParams({
                name: data.name,
                birth_date: data.birth_date,
                phone: data.phone,
                identity_number: data.identity_number,
            });

            if (donor) {
                params.set('except', String(donor.id));
            }

            fetch(`${route('donors.check-duplicates')}?${params.toString()}`, { headers: { Accept: 'application/json' } })
                .then((response) => (response.ok ? response.json() : { candidates: [] }))
                .then((json: { candidates: Candidate[] }) => setCandidates(json.candidates))
                .catch(() => setCandidates([]));
        }, 500);

        return () => window.clearTimeout(timer);
    }, [data.name, data.birth_date, data.phone, data.identity_number, donor]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (editing) {
            put(route('donors.update', donor.id));
        } else {
            post(route('donors.store'));
        }
    };

    const groupLocked = donor?.blood_group_confirmed ?? false;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editing ? `Ubah ${donor.name}` : 'Pendonor Baru'} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={editing ? `Ubah Data ${donor.name}` : 'Registrasi Pendonor Baru'}
                    description={
                        editing
                            ? `No. pendonor ${donor.donor_number}`
                            : 'Nomor pendonor dibuat otomatis. Pastikan pendonor belum terdaftar sebelumnya.'
                    }
                />

                {!editing && candidates.length > 0 && (
                    <div className="grid gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4" /> Kemungkinan pendonor sudah terdaftar
                        </p>
                        <ul className="grid gap-1 text-sm">
                            {candidates.map((candidate) => (
                                <li key={candidate.id}>
                                    <Link href={route('donors.show', candidate.id)} className="font-medium underline">
                                        {candidate.name} ({candidate.donor_number})
                                    </Link>
                                    {candidate.birth_date && ` · lahir ${formatDate(candidate.birth_date)}`} — {candidate.reasons.join(', ')}
                                </li>
                            ))}
                        </ul>
                        <label className="flex items-center gap-3 text-sm">
                            <Checkbox
                                checked={data.confirm_not_duplicate}
                                onCheckedChange={(checked) => setData('confirm_not_duplicate', checked === true)}
                            />
                            Saya sudah memeriksa; ini orang yang berbeda.
                        </label>
                        <InputError message={errors.confirm_not_duplicate} />
                    </div>
                )}
                {!editing && candidates.length === 0 && errors.confirm_not_duplicate && (
                    <div className="grid gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        <InputError message={errors.confirm_not_duplicate} />
                        <label className="flex items-center gap-3">
                            <Checkbox
                                checked={data.confirm_not_duplicate}
                                onCheckedChange={(checked) => setData('confirm_not_duplicate', checked === true)}
                            />
                            Saya sudah memeriksa; ini orang yang berbeda.
                        </label>
                    </div>
                )}

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Identitas</h2>
                    <div className="grid gap-4 md:grid-cols-[180px_1fr]">
                        <Field label="Jenis identitas" htmlFor="identity_type" error={errors.identity_type}>
                            <NativeSelect id="identity_type" value={data.identity_type} onChange={(e) => setData('identity_type', e.target.value)}>
                                {options.identity_types.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            label="Nomor identitas"
                            htmlFor="identity_number"
                            error={errors.identity_number}
                            hint="Dianjurkan diisi untuk mencegah data ganda. Disamarkan pada daftar."
                        >
                            <Input
                                id="identity_number"
                                value={data.identity_number}
                                onChange={(e) => setData('identity_number', e.target.value)}
                                inputMode={data.identity_type === 'nik' ? 'numeric' : 'text'}
                                autoComplete="off"
                            />
                        </Field>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field label="Nama lengkap" htmlFor="name" error={errors.name} required>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="off" />
                        </Field>
                        <Field label="Jenis kelamin" htmlFor="gender" error={errors.gender} required>
                            <NativeSelect id="gender" value={data.gender} onChange={(e) => setData('gender', e.target.value)} required>
                                <option value="">Pilih…</option>
                                <option value="L">Laki-laki</option>
                                <option value="P">Perempuan</option>
                            </NativeSelect>
                        </Field>
                        <Field label="Tempat lahir" htmlFor="birth_place" error={errors.birth_place}>
                            <Input id="birth_place" value={data.birth_place} onChange={(e) => setData('birth_place', e.target.value)} />
                        </Field>
                        <Field label="Tanggal lahir" htmlFor="birth_date" error={errors.birth_date} required>
                            <Input
                                id="birth_date"
                                type="date"
                                value={data.birth_date}
                                onChange={(e) => setData('birth_date', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                </section>

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Golongan darah & kategori</h2>
                    <div className="grid gap-4 md:grid-cols-3">
                        <Field
                            label="Golongan darah"
                            htmlFor="blood_group"
                            error={errors.blood_group}
                            hint={
                                groupLocked
                                    ? 'Terkonfirmasi laboratorium; diubah melalui modul laboratorium.'
                                    : 'Sesuai pengakuan/kartu donor; dikonfirmasi laboratorium.'
                            }
                        >
                            <NativeSelect
                                id="blood_group"
                                value={data.blood_group}
                                onChange={(e) => setData('blood_group', e.target.value)}
                                disabled={groupLocked}
                            >
                                <option value="">Belum diketahui</option>
                                {options.blood_groups.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Rhesus" htmlFor="rhesus" error={errors.rhesus}>
                            <NativeSelect id="rhesus" value={data.rhesus} onChange={(e) => setData('rhesus', e.target.value)} disabled={groupLocked}>
                                <option value="">Belum diketahui</option>
                                {options.rhesus.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            label="Kategori bawaan"
                            htmlFor="default_category"
                            error={errors.default_category}
                            required
                            hint="Kategori per kunjungan dipilih saat skrining."
                        >
                            <NativeSelect
                                id="default_category"
                                value={data.default_category}
                                onChange={(e) => setData('default_category', e.target.value)}
                            >
                                {options.categories.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                </section>

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Kontak & alamat</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field label="Telepon/WhatsApp" htmlFor="phone" error={errors.phone}>
                            <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        </Field>
                        <Field label="Email" htmlFor="email" error={errors.email}>
                            <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        </Field>
                        <Field label="Alamat" htmlFor="address" error={errors.address}>
                            <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        </Field>
                        <Field label="Kota/Kabupaten" htmlFor="city" error={errors.city}>
                            <Input id="city" value={data.city} onChange={(e) => setData('city', e.target.value)} />
                        </Field>
                        <Field label="Pekerjaan" htmlFor="occupation" error={errors.occupation}>
                            <Input id="occupation" value={data.occupation} onChange={(e) => setData('occupation', e.target.value)} />
                        </Field>
                    </div>
                    <label className="flex items-start gap-3 text-sm">
                        <Checkbox
                            className="mt-0.5"
                            checked={data.contact_consent}
                            onCheckedChange={(checked) => setData('contact_consent', checked === true)}
                        />
                        <span>
                            Pendonor bersedia dihubungi UDD (pengingat donor, panggilan kebutuhan darah).
                            <span className="text-muted-foreground block text-xs">Persetujuan dicatat dengan waktu; dapat dicabut kapan saja.</span>
                        </span>
                    </label>
                    <Field label="Catatan" htmlFor="notes" error={errors.notes} hint="Jangan menulis data kesehatan di sini; gunakan form skrining.">
                        <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} />
                    </Field>
                    {editing && (
                        <label className="flex items-center gap-3 text-sm">
                            <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                            Data pendonor aktif
                        </label>
                    )}
                </section>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" asChild>
                        <Link href={editing ? route('donors.show', donor.id) : route('donors.index')}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        {editing ? 'Simpan Perubahan' : 'Daftarkan Pendonor'}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
