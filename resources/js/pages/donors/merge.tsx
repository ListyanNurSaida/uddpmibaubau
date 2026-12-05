import InputError from '@/components/input-error';
import FilterBar from '@/components/shared/filter-bar';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Summary {
    id: number;
    donor_number: string;
    name: string;
    gender: string;
    identity_type: string | null;
    identity_number: string | null;
    birth_place: string | null;
    birth_date: string | null;
    blood_group: string | null;
    rhesus: string | null;
    blood_group_label: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    occupation: string | null;
    donation_count: number;
    screening_count: number;
    last_donation_at: string | null;
    created_at: string | null;
    [key: string]: string | number | null;
}

interface Props {
    primary: Summary;
    secondary: Summary | null;
    results: Summary[];
    search: string;
    fields: Array<{ key: string; label: string }>;
}

export default function MergeDonors({ primary, secondary, results, search, fields }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: primary.donor_number, href: `/donors/${primary.id}` },
        { title: 'Gabungkan', href: `/donors/${primary.id}/merge` },
    ];

    const { data, setData, post, processing, errors } = useForm({
        secondary_id: secondary?.id ?? 0,
        fields: [] as string[],
        reason: '',
    });

    const differingFields = secondary
        ? fields.filter((field) => (secondary[field.key] ?? null) !== null && secondary[field.key] !== primary[field.key])
        : [];
    const identityConflict =
        secondary && primary.identity_number && secondary.identity_number && primary.identity_number !== secondary.identity_number;

    const show = (summary: Summary, key: string) => {
        const value = summary[key];

        if (value === null || value === '') {
            return '—';
        }

        return key === 'birth_date' ? formatDate(String(value)) : String(value);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('donors.merge.store', primary.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gabungkan Data Pendonor" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Gabungkan Data Pendonor"
                    description={`Data utama: ${primary.name} (${primary.donor_number}). Riwayat skrining & donasi data lain dipindahkan ke data utama; data lain diarsipkan.`}
                />

                {!secondary && (
                    <div className="grid gap-3">
                        <FilterBar
                            search={search}
                            searchPlaceholder="Cari data yang akan digabung (nama, nomor, NIK, telepon)…"
                            onSearch={(value) => router.get(route('donors.merge', primary.id), { search: value }, { preserveState: true })}
                        />
                        {results.map((result) => (
                            <button
                                key={result.id}
                                type="button"
                                onClick={() => router.get(route('donors.merge', primary.id), { with: result.id })}
                                className="hover:bg-muted/50 flex items-center justify-between rounded-lg border p-3 text-left text-sm"
                            >
                                <span>
                                    <span className="font-medium">{result.name}</span>{' '}
                                    <span className="text-muted-foreground">({result.donor_number})</span>
                                </span>
                                <span className="text-muted-foreground text-xs">
                                    lahir {result.birth_date ? formatDate(result.birth_date) : '—'} · {result.donation_count}× donasi
                                </span>
                            </button>
                        ))}
                        {search && results.length === 0 && <p className="text-muted-foreground text-sm">Tidak ditemukan.</p>}
                    </div>
                )}

                {secondary && (
                    <form onSubmit={submit} className="grid gap-6">
                        {identityConflict && (
                            <div className="flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:bg-red-950 dark:text-red-200">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                Nomor identitas kedua data berbeda — kemungkinan orang yang berbeda. Penggabungan akan ditolak sampai nomor identitas
                                diperbaiki.
                            </div>
                        )}

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Data</th>
                                        <th className="px-4 py-3 font-medium">Utama — {primary.donor_number}</th>
                                        <th className="px-4 py-3 font-medium">Digabung — {secondary.donor_number}</th>
                                        <th className="px-4 py-3 font-medium">Ambil dari data digabung</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    <tr>
                                        <td className="px-4 py-2.5">Nama</td>
                                        <td className="px-4 py-2.5 font-medium">{primary.name}</td>
                                        <td className="px-4 py-2.5">{secondary.name}</td>
                                        <td className="text-muted-foreground px-4 py-2.5 text-xs">Nama utama dipertahankan</td>
                                    </tr>
                                    {fields.map((field) => {
                                        const differs = differingFields.some((item) => item.key === field.key);

                                        return (
                                            <tr key={field.key} className={differs ? 'bg-amber-50/50 dark:bg-amber-950/20' : undefined}>
                                                <td className="px-4 py-2.5">{field.label}</td>
                                                <td className="px-4 py-2.5">{show(primary, field.key)}</td>
                                                <td className="px-4 py-2.5">{show(secondary, field.key)}</td>
                                                <td className="px-4 py-2.5">
                                                    {differs && (
                                                        <Checkbox
                                                            checked={data.fields.includes(field.key)}
                                                            onCheckedChange={(checked) =>
                                                                setData(
                                                                    'fields',
                                                                    checked === true
                                                                        ? [...data.fields, field.key]
                                                                        : data.fields.filter((item) => item !== field.key),
                                                                )
                                                            }
                                                            aria-label={`Ambil ${field.label}`}
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    <tr>
                                        <td className="px-4 py-2.5">Riwayat</td>
                                        <td className="px-4 py-2.5">
                                            {primary.screening_count} skrining · {primary.donation_count}× donasi
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {secondary.screening_count} skrining · {secondary.donation_count}× donasi
                                        </td>
                                        <td className="text-muted-foreground px-4 py-2.5 text-xs">Selalu dipindahkan</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="reason">Alasan penggabungan *</Label>
                            <Textarea
                                id="reason"
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                rows={2}
                                placeholder="mis. Pendonor terdaftar dua kali saat kegiatan mobil unit; diverifikasi dengan KTP."
                            />
                            <InputError message={errors.reason} />
                            <InputError message={errors.secondary_id} />
                        </div>

                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" asChild>
                                <Link href={route('donors.merge', primary.id)}>Pilih data lain</Link>
                            </Button>
                            <Button type="submit" variant="destructive" disabled={processing || !!identityConflict}>
                                {processing && <LoaderCircle className="animate-spin" />}
                                Gabungkan ke {primary.donor_number}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
