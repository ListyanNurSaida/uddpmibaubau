import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { LabStatusBadge } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, X } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Item {
    id: number;
    code: string;
    name: string;
    attributes: { shelf_life_days?: number; storage_temp_min?: number; storage_temp_max?: number } | null;
}

interface Props {
    unit: {
        id: number;
        bag_number: string;
        collected_at: string;
        lab_status: string;
        blood_group: string | null;
        bag_type: string | null;
        volume_ml: number | null;
    };
    types: Item[];
    locations: Array<{ id: number; code: string; name: string; attributes: { temp_min?: number; temp_max?: number } | null }>;
}

type Product = {
    component_type_id: string;
    volume_ml: string;
    expires_at: string;
    storage_location_id: string;
};

function toLocal(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function Process({ unit, types, locations }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stok Darah', href: '/stock' },
        { title: 'Pengolahan', href: '/stock/processing' },
        { title: unit.bag_number, href: `/stock/processing/${unit.id}` },
    ];

    const { data, setData, post, processing, errors, transform } = useForm({
        produced_at: toLocal(new Date()),
        products: [{ component_type_id: '', volume_ml: '', expires_at: '', storage_location_id: '' }] as Product[],
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    /** Saran kedaluwarsa = tanggal pengambilan + masa simpan di Master Data (bila diisi sesuai SOP). */
    const suggestExpiry = (typeId: string): string => {
        const days = types.find((type) => String(type.id) === typeId)?.attributes?.shelf_life_days;

        if (!days) {
            return '';
        }

        const date = new Date(unit.collected_at);
        date.setDate(date.getDate() + Number(days));

        return toLocal(date);
    };

    const update = (index: number, field: keyof Product, value: string) =>
        setData(
            'products',
            data.products.map((product, i) =>
                i === index
                    ? {
                          ...product,
                          [field]: value,
                          ...(field === 'component_type_id' && !product.expires_at ? { expires_at: suggestExpiry(value) } : {}),
                      }
                    : product,
            ),
        );

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            produced_at: values.produced_at.replace('T', ' ') + ':00',
            products: values.products.map((product) => ({
                ...product,
                volume_ml: product.volume_ml === '' ? null : product.volume_ml,
                expires_at: product.expires_at.replace('T', ' '),
            })),
        }));
        post(route('stock.processing.store', unit.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Olah ${unit.bag_number}`} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Pengolahan Kantong ${unit.bag_number}`}
                    description={`Diambil ${formatDateTime(unit.collected_at)} · ${unit.bag_type ?? 'jenis kantong ?'} · ${unit.volume_ml ?? '?'} ml`}
                />
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="text-muted-foreground">Laboratorium:</span>
                    <LabStatusBadge status={unit.lab_status} />
                    <span className="text-muted-foreground">· Produk masuk karantina sampai dirilis oleh petugas berwenang.</span>
                </div>
                {unit.lab_status === 'fail' && (
                    <p className="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:bg-red-950 dark:text-red-200">
                        Hasil lab tidak memenuhi syarat: produk akan langsung berstatus tidak layak.
                    </p>
                )}

                <div className="grid gap-2 md:max-w-xs">
                    <Label htmlFor="produced_at">Waktu pengolahan</Label>
                    <Input id="produced_at" type="datetime-local" value={data.produced_at} onChange={(e) => setData('produced_at', e.target.value)} />
                    <InputError message={errors.produced_at} />
                </div>

                <section className="grid gap-3">
                    <h2 className="font-semibold">Produk yang dihasilkan</h2>
                    {types.length === 0 && (
                        <p className="text-destructive text-sm">Belum ada jenis komponen. Tambahkan di Pengaturan → Master Data → Komponen Darah.</p>
                    )}
                    {data.products.map((product, index) => {
                        const type = types.find((item) => String(item.id) === product.component_type_id);

                        return (
                            <div key={index} className="grid gap-3 rounded-xl border p-4 md:grid-cols-[1.3fr_110px_1fr_1.2fr_auto] md:items-end">
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`type-${index}`}>Komponen</Label>
                                    <NativeSelect
                                        id={`type-${index}`}
                                        value={product.component_type_id}
                                        onChange={(e) => update(index, 'component_type_id', e.target.value)}
                                    >
                                        <option value="">Pilih…</option>
                                        {types.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.code} — {item.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={errorFor(`products.${index}.component_type_id`)} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`vol-${index}`}>Volume (ml)</Label>
                                    <Input
                                        id={`vol-${index}`}
                                        type="number"
                                        min={1}
                                        value={product.volume_ml}
                                        onChange={(e) => update(index, 'volume_ml', e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`exp-${index}`}>Kedaluwarsa</Label>
                                    <Input
                                        id={`exp-${index}`}
                                        type="datetime-local"
                                        value={product.expires_at}
                                        onChange={(e) => update(index, 'expires_at', e.target.value)}
                                    />
                                    <span className="text-muted-foreground text-[11px]">
                                        {type?.attributes?.shelf_life_days
                                            ? `Saran: ${type.attributes.shelf_life_days} hari dari pengambilan (Master Data)`
                                            : 'Isi sesuai SOP'}
                                    </span>
                                    <InputError message={errorFor(`products.${index}.expires_at`)} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`loc-${index}`}>Lokasi penyimpanan</Label>
                                    <NativeSelect
                                        id={`loc-${index}`}
                                        value={product.storage_location_id}
                                        onChange={(e) => update(index, 'storage_location_id', e.target.value)}
                                    >
                                        <option value="">Pilih…</option>
                                        {locations.map((location) => (
                                            <option key={location.id} value={location.id}>
                                                {location.name}
                                                {location.attributes?.temp_min !== undefined &&
                                                    ` (${location.attributes.temp_min}–${location.attributes.temp_max ?? '…'} °C)`}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={errorFor(`products.${index}.storage_location_id`)} />
                                </div>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    disabled={data.products.length === 1}
                                    onClick={() =>
                                        setData(
                                            'products',
                                            data.products.filter((_, i) => i !== index),
                                        )
                                    }
                                    aria-label="Hapus produk"
                                >
                                    <X />
                                </Button>
                            </div>
                        );
                    })}
                    <Button
                        type="button"
                        variant="outline"
                        className="w-fit"
                        onClick={() =>
                            setData('products', [
                                ...data.products,
                                {
                                    component_type_id: '',
                                    volume_ml: '',
                                    expires_at: '',
                                    storage_location_id: data.products[0]?.storage_location_id ?? '',
                                },
                            ])
                        }
                    >
                        <Plus /> Tambah produk
                    </Button>
                    <InputError message={errors.products} />
                </section>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" asChild>
                        <Link href={route('stock.processing.index')}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Hasil Pengolahan
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
