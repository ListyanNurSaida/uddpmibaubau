import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { DownloadCloud, LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Category = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    classification_code: string | null;
    number_format: string | null;
    restricted: boolean;
    preview: string;
};

interface Props {
    settings: { outgoing_format: string; outgoing_reset: string; incoming_format: string; incoming_reset: string; reminder_days: number };
    categories: Category[];
    resetOptions: Record<string, string>;
    uddCode: string | null;
    defaultsAvailable: number;
    can: { update: boolean; manageCategories: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Persuratan', href: '/settings/letters' }];

const tokens: Array<[string, string]> = [
    ['{SEQ:3}', 'Nomor urut, 3 digit (wajib)'],
    ['{KODE}', 'Kode klasifikasi jenis surat (atau kode jenis)'],
    ['{UDD}', 'Kode UDD'],
    ['{BULAN_ROMAWI}', 'Bulan romawi, mis. XII (alias: {ROMAWI})'],
    ['{BULAN}', 'Bulan 2 digit (alias: {MM})'],
    ['{TAHUN}', 'Tahun 4 digit (alias: {YYYY})'],
    ['{TAHUN2}', 'Tahun 2 digit (alias: {YY})'],
];

const incomingResets: Record<string, string> = { year: 'Setiap tahun', month: 'Setiap bulan', never: 'Tidak pernah' };

export default function LetterSettings({ settings, categories, resetOptions, uddCode, defaultsAvailable, can }: Props) {
    const { data, setData, put, processing, errors, isDirty } = useForm(settings);
    const [loading, setLoading] = useState(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.letters.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Persuratan" />
            <div className="flex max-w-5xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Persuratan"
                    description="Pola penomoran surat keluar dan agenda surat masuk. Perubahan hanya berlaku untuk nomor berikutnya; nomor yang sudah terbit tidak berubah."
                />

                <form onSubmit={submit} className="grid gap-5 rounded-xl border p-5">
                    <fieldset disabled={!can.update} className="grid gap-5 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="outgoing_format">Pola nomor surat keluar</Label>
                            <Input
                                id="outgoing_format"
                                className="font-mono"
                                value={data.outgoing_format}
                                onChange={(e) => setData('outgoing_format', e.target.value)}
                            />
                            <InputError message={errors.outgoing_format} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="outgoing_reset">Nomor urut surat keluar dimulai ulang</Label>
                            <NativeSelect id="outgoing_reset" value={data.outgoing_reset} onChange={(e) => setData('outgoing_reset', e.target.value)}>
                                {Object.entries(resetOptions).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.outgoing_reset} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="incoming_format">Pola nomor agenda surat masuk</Label>
                            <Input
                                id="incoming_format"
                                className="font-mono"
                                value={data.incoming_format}
                                onChange={(e) => setData('incoming_format', e.target.value)}
                            />
                            <InputError message={errors.incoming_format} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="incoming_reset">Nomor agenda dimulai ulang</Label>
                            <NativeSelect id="incoming_reset" value={data.incoming_reset} onChange={(e) => setData('incoming_reset', e.target.value)}>
                                {Object.entries(incomingResets).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.incoming_reset} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="reminder_days">Pengingat disposisi (hari sebelum tenggat)</Label>
                            <Input
                                id="reminder_days"
                                type="number"
                                min={0}
                                max={14}
                                value={data.reminder_days}
                                onChange={(e) => setData('reminder_days', Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">
                                0 = hanya diingatkan saat tenggat terlewati. Dikirim terjadwal setiap pagi pukul 07.30.
                            </p>
                            <InputError message={errors.reminder_days} />
                        </div>
                    </fieldset>
                    <div className="bg-muted/40 grid gap-1 rounded-lg p-3 text-xs">
                        <span className="font-medium">
                            Penanda yang tersedia{' '}
                            {uddCode && (
                                <>
                                    (kode UDD: <code>{uddCode}</code>)
                                </>
                            )}
                        </span>
                        <ul className="grid gap-x-6 gap-y-0.5 sm:grid-cols-2">
                            {tokens.map(([token, label]) => (
                                <li key={token}>
                                    <code>{token}</code> — {label}
                                </li>
                            ))}
                        </ul>
                        <span className="text-muted-foreground">
                            Panjang digit urut bebas, mis. {'{SEQ:4}'}. Pola per jenis surat dapat diatur di Master Data → Kategori Surat.
                        </span>
                    </div>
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
                            <h2 className="font-semibold">Jenis surat & contoh nomor berikutnya</h2>
                            <p className="text-muted-foreground text-sm">
                                Contoh dihitung dari pola tersimpan; nomor final baru diberikan saat surat disetujui.
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {can.update && defaultsAvailable > 0 && (
                                <Button
                                    variant="outline"
                                    disabled={loading}
                                    onClick={() =>
                                        router.post(
                                            route('settings.letters.defaults'),
                                            {},
                                            { preserveScroll: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) },
                                        )
                                    }
                                >
                                    <DownloadCloud /> Muat {defaultsAvailable} jenis bawaan
                                </Button>
                            )}
                            {can.manageCategories && (
                                <Button variant="outline" asChild>
                                    <Link href={route('settings.master-data.index', 'letter-categories')}>Kelola jenis surat</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                    {categories.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada jenis surat.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr className="border-b">
                                        <th className="py-2 pr-3 font-medium">Kode</th>
                                        <th className="py-2 pr-3 font-medium">Jenis surat</th>
                                        <th className="py-2 pr-3 font-medium">Klasifikasi</th>
                                        <th className="py-2 pr-3 font-medium">Contoh nomor</th>
                                        <th className="py-2 font-medium">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {categories.map((category) => (
                                        <tr key={category.id} className="border-b last:border-0">
                                            <td className="py-2 pr-3 font-mono">{category.code}</td>
                                            <td className="py-2 pr-3">
                                                {category.name}
                                                {category.restricted && (
                                                    <span className="ml-2 text-xs text-amber-700 dark:text-amber-400">terbatas</span>
                                                )}
                                            </td>
                                            <td className="py-2 pr-3 font-mono">{category.classification_code ?? '—'}</td>
                                            <td className="py-2 pr-3 font-mono">
                                                {category.preview}
                                                {category.number_format && (
                                                    <span className="text-muted-foreground block text-[11px]">pola khusus</span>
                                                )}
                                            </td>
                                            <td className="py-2">
                                                <StatusBadge
                                                    tone={category.is_active ? 'success' : 'neutral'}
                                                    label={category.is_active ? 'Aktif' : 'Nonaktif'}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
