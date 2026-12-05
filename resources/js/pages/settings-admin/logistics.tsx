import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { DownloadCloud, LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    settings: { expiry_warning_days: number; maintenance_warning_days: number; emergency_approval_hours: number; separate_inspection: boolean };
    numbering: Array<{ key: string; label: string; format: string; next: string }>;
    masters: Array<{ type: string; label: string; count: number; missing: number }>;
    can: { update: boolean; masterData: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Logistik', href: '/settings/logistics' }];

export default function LogisticSettings({ settings, numbering, masters, can }: Props) {
    const { data, setData, put, processing, errors, isDirty } = useForm(settings);
    const [loading, setLoading] = useState(false);
    const missing = masters.reduce((sum, item) => sum + item.missing, 0);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.logistics.update'), { preserveScroll: true });
    };

    const number = (field: 'expiry_warning_days' | 'maintenance_warning_days' | 'emergency_approval_hours', label: string, hint: string) => (
        <div className="grid gap-1.5">
            <Label htmlFor={field}>{label}</Label>
            <Input id={field} type="number" min={0} value={data[field]} onChange={(e) => setData(field, Number(e.target.value))} />
            <p className="text-muted-foreground text-xs">{hint}</p>
            <InputError message={errors[field]} />
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Logistik" />
            <div className="flex max-w-5xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Logistik"
                    description="Batas peringatan dan pemisahan tugas. Metode penilaian persediaan belum diterapkan sampai ditetapkan bagian keuangan."
                />

                <form onSubmit={submit} className="grid gap-5 rounded-xl border p-5">
                    <fieldset disabled={!can.update} className="grid gap-5 md:grid-cols-3">
                        {number('expiry_warning_days', 'Peringatan kedaluwarsa (hari)', 'Batch yang kedaluwarsa dalam rentang ini ditandai.')}
                        {number(
                            'maintenance_warning_days',
                            'Peringatan pemeliharaan aset (hari)',
                            'Aset yang jadwal pemeliharaannya mendekat ditandai.',
                        )}
                        {number(
                            'emergency_approval_hours',
                            'Batas pengesahan pengeluaran darurat (jam)',
                            'Lewat batas ini, pengeluaran darurat ditandai terlambat.',
                        )}
                        <label className="flex items-start gap-2 text-sm md:col-span-3">
                            <Checkbox
                                checked={data.separate_inspection}
                                onCheckedChange={(checked) => setData('separate_inspection', checked === true)}
                                className="mt-0.5"
                            />
                            <span>
                                Pemeriksa penerimaan barang harus berbeda dari petugas yang mencatat penerimaan
                                <span className="text-muted-foreground block text-xs">
                                    Disarankan aktif. Persetujuan pengadaan, permintaan barang, berita acara, dan opname selalu oleh orang yang
                                    berbeda dari pembuatnya.
                                </span>
                            </span>
                        </label>
                    </fieldset>
                    {can.update && (
                        <div>
                            <Button type="submit" disabled={processing || !isDirty}>
                                {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
                            </Button>
                        </div>
                    )}
                </form>

                <section className="grid gap-3 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="font-semibold">Kategori & satuan barang</h2>
                            <p className="text-muted-foreground text-sm">{masters.map((item) => `${item.label}: ${item.count}`).join(' · ')}</p>
                        </div>
                        <div className="flex gap-2">
                            {can.update && missing > 0 && (
                                <Button
                                    variant="outline"
                                    disabled={loading}
                                    onClick={() =>
                                        router.post(
                                            route('settings.logistics.defaults'),
                                            {},
                                            { preserveScroll: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) },
                                        )
                                    }
                                >
                                    <DownloadCloud /> Muat {missing} isian bawaan
                                </Button>
                            )}
                            {can.masterData && (
                                <Button variant="outline" asChild>
                                    <Link href={route('settings.master-data.index', 'logistic-units')}>Kelola satuan</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Penomoran dokumen</h2>
                        <p className="text-muted-foreground text-sm">
                            Pola diatur lewat variabel .env (lihat panduan deployment). Nomor diberikan atomik dan tidak pernah dipakai ulang.
                        </p>
                    </div>
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr className="border-b">
                                <th className="py-2 pr-3 font-medium">Dokumen</th>
                                <th className="py-2 pr-3 font-medium">Pola</th>
                                <th className="py-2 font-medium">Nomor berikutnya</th>
                            </tr>
                        </thead>
                        <tbody>
                            {numbering.map((item) => (
                                <tr key={item.key} className="border-b last:border-0">
                                    <td className="py-2 pr-3">{item.label}</td>
                                    <td className="py-2 pr-3 font-mono text-xs">{item.format}</td>
                                    <td className="py-2 font-mono text-xs">{item.next}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            </div>
        </AppLayout>
    );
}
