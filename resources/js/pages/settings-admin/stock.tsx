import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    settings: { near_expiry_days: number; picking_policy: string; public_enabled: boolean };
    thresholds: Array<{
        id: number;
        component_type_id: number | null;
        abo: string;
        critical_below: number;
        low_below: number;
        component: string | null;
    }>;
    types: Array<{ id: number; code: string; name: string; attributes: { show_public?: string } | null }>;
    abo: string[];
    can: { update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Stok Darah', href: '/settings/stock' }];

export default function StockSettings({ settings, thresholds, types, abo, can }: Props) {
    const form = useForm({
        near_expiry_days: String(settings.near_expiry_days),
        picking_policy: settings.picking_policy,
        public_enabled: settings.public_enabled as boolean,
    });
    const threshold = useForm({ component_type_id: '', abo: abo[0], critical_below: '', low_below: '' });
    const publicTypes = types.filter((type) => type.attributes?.show_public === 'yes');

    const save: FormEventHandler = (event) => {
        event.preventDefault();
        form.put(route('settings.stock.update'), { preserveScroll: true });
    };

    const saveThreshold: FormEventHandler = (event) => {
        event.preventDefault();
        threshold.transform((values) => ({ ...values, component_type_id: values.component_type_id || null }));
        threshold.post(route('settings.stock.thresholds.store'), {
            preserveScroll: true,
            onSuccess: () => threshold.reset('critical_below', 'low_below'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Stok Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Stok Darah"
                    description="Kebijakan pengeluaran, penanda kedaluwarsa, ambang stok minimum, dan tampilan stok publik. Sesuaikan dengan SOP dan kebijakan UDD."
                />

                <form onSubmit={save} className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Kebijakan umum</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="policy">Urutan pengeluaran kantong</Label>
                            <NativeSelect
                                id="policy"
                                value={form.data.picking_policy}
                                onChange={(e) => form.setData('picking_policy', e.target.value)}
                                disabled={!can.update}
                            >
                                <option value="fefo">FEFO — kedaluwarsa terdekat lebih dahulu</option>
                                <option value="fifo">FIFO — produksi terlama lebih dahulu</option>
                            </NativeSelect>
                            <p className="text-muted-foreground text-xs">Mengeluarkan kantong di luar urutan wajib disertai alasan.</p>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="near">Tandai "mendekati kedaluwarsa" bila tersisa ≤ (hari)</Label>
                            <Input
                                id="near"
                                type="number"
                                min={0}
                                max={60}
                                value={form.data.near_expiry_days}
                                onChange={(e) => form.setData('near_expiry_days', e.target.value)}
                                disabled={!can.update}
                            />
                            <InputError message={form.errors.near_expiry_days} />
                        </div>
                    </div>
                    <label className="flex items-start gap-3 text-sm">
                        <Checkbox
                            className="mt-0.5"
                            checked={form.data.public_enabled}
                            onCheckedChange={(checked) => form.setData('public_enabled', checked === true)}
                            disabled={!can.update}
                        />
                        <span>
                            Tampilkan stok di landing page
                            <span className="text-muted-foreground block text-xs">
                                Hanya jumlah kantong rilis & belum kedaluwarsa per golongan untuk komponen bertanda "Tampil di stok publik" (Master
                                Data → Komponen Darah). Saat ini:{' '}
                                {publicTypes.length > 0 ? publicTypes.map((type) => type.code).join(', ') : 'belum ada komponen yang ditandai'}.
                            </span>
                        </span>
                    </label>
                    {can.update && (
                        <div className="flex justify-end">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Simpan
                            </Button>
                        </div>
                    )}
                </form>

                <section className="grid gap-4 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Ambang stok minimum</h2>
                        <p className="text-muted-foreground text-sm">
                            Jumlah kantong tersedia di bawah "kritis" → Kritis; di bawah "menipis" → Menipis. Ambang "Semua komponen" juga dipakai
                            untuk warna stok di landing page. Tanpa ambang, landing page hanya menampilkan jumlah.
                        </p>
                    </div>
                    {thresholds.length > 0 && (
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="py-2 font-medium">Komponen</th>
                                    <th className="py-2 font-medium">Gol.</th>
                                    <th className="py-2 text-right font-medium">Kritis bila &lt;</th>
                                    <th className="py-2 text-right font-medium">Menipis bila &lt;</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {thresholds.map((item) => (
                                    <tr key={item.id}>
                                        <td className="py-2">{item.component ?? 'Semua komponen'}</td>
                                        <td className="py-2 font-semibold">{item.abo}</td>
                                        <td className="py-2 text-right tabular-nums">{item.critical_below}</td>
                                        <td className="py-2 text-right tabular-nums">{item.low_below}</td>
                                        <td className="py-2 text-right">
                                            {can.update && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-destructive"
                                                    onClick={() =>
                                                        router.delete(route('settings.stock.thresholds.destroy', item.id), { preserveScroll: true })
                                                    }
                                                    aria-label="Hapus ambang"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {can.update && (
                        <form onSubmit={saveThreshold} className="grid gap-3 md:grid-cols-[1.5fr_100px_120px_120px_auto] md:items-end">
                            <div className="grid gap-1.5">
                                <Label htmlFor="th-type">Komponen</Label>
                                <NativeSelect
                                    id="th-type"
                                    value={threshold.data.component_type_id}
                                    onChange={(e) => threshold.setData('component_type_id', e.target.value)}
                                >
                                    <option value="">Semua komponen</option>
                                    {types.map((type) => (
                                        <option key={type.id} value={type.id}>
                                            {type.code} — {type.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="th-abo">Gol.</Label>
                                <NativeSelect id="th-abo" value={threshold.data.abo} onChange={(e) => threshold.setData('abo', e.target.value)}>
                                    {abo.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="th-critical">Kritis bila &lt;</Label>
                                <Input
                                    id="th-critical"
                                    type="number"
                                    min={0}
                                    value={threshold.data.critical_below}
                                    onChange={(e) => threshold.setData('critical_below', e.target.value)}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="th-low">Menipis bila &lt;</Label>
                                <Input
                                    id="th-low"
                                    type="number"
                                    min={0}
                                    value={threshold.data.low_below}
                                    onChange={(e) => threshold.setData('low_below', e.target.value)}
                                />
                            </div>
                            <Button type="submit" disabled={threshold.processing}>
                                Simpan ambang
                            </Button>
                            <div className="md:col-span-5">
                                <InputError message={threshold.errors.low_below ?? threshold.errors.critical_below} />
                            </div>
                        </form>
                    )}
                </section>

                <p className="text-muted-foreground text-sm">
                    Masa simpan dan suhu komponen diatur di{' '}
                    <Link href={route('settings.master-data.index', 'blood-components')} className="underline">
                        Master Data → Komponen Darah
                    </Link>{' '}
                    dan{' '}
                    <Link href={route('settings.master-data.index', 'storage-locations')} className="underline">
                        Lokasi Penyimpanan
                    </Link>
                    .
                </p>
            </div>
        </AppLayout>
    );
}
