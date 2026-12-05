import ScanInput from '@/components/donor/scan-input';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    screening: {
        id: number;
        category: string;
        category_label: string;
        location_type: string;
        location_name: string | null;
        screened_at: string;
        hospital: string | null;
    };
    donor: {
        id: number;
        donor_number: string;
        name: string;
        gender: string;
        age: number | null;
        blood_group_label: string | null;
        donation_count: number;
    };
    bagTypes: Array<{ id: number; code: string; name: string; attributes: { volume_ml?: number } | null }>;
    collectors: Array<{ id: number; name: string; employee_number: string }>;
    defaultCollectorId: number | null;
    nextBagNumber: string;
    locationTypes: Array<{ value: string; label: string }>;
}

/** Waktu lokal untuk input datetime-local (zona waktu perangkat). */
function localNow(offsetMinutes = 0): string {
    const date = new Date(Date.now() + offsetMinutes * 60_000);
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function DonationCreate({ screening, donor, bagTypes, collectors, defaultCollectorId, nextBagNumber, locationTypes }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pendonor', href: '/donors' },
        { title: donor.donor_number, href: `/donors/${donor.id}` },
        { title: 'Pengambilan Darah', href: `/screenings/${screening.id}/donation/create` },
    ];
    const [bagMode, setBagMode] = useState<'auto' | 'scan'>('auto');

    const { data, setData, post, processing, errors, transform } = useForm({
        bag_number: '',
        bag_type_id: bagTypes.length === 1 ? String(bagTypes[0].id) : '',
        status: 'completed',
        incomplete_reason: '',
        volume_ml: '',
        started_at: localNow(-10),
        ended_at: localNow(),
        location_type: screening.location_type,
        location_name: screening.location_name ?? '',
        collector_id: defaultCollectorId ? String(defaultCollectorId) : '',
        notes: '',
    });

    const selectedBag = bagTypes.find((bag) => String(bag.id) === data.bag_type_id);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            ...values,
            bag_number: bagMode === 'scan' ? values.bag_number : '',
            started_at: values.started_at.replace('T', ' ') + ':00',
            ended_at: values.ended_at ? values.ended_at.replace('T', ' ') + ':00' : null,
            volume_ml: values.volume_ml === '' ? null : values.volume_ml,
        }));
        post(route('donations.store', screening.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengambilan Darah" />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengambilan Darah"
                    description={`${donor.name} · ${donor.donor_number} · Gol. ${donor.blood_group_label ?? '?'} · donasi ke-${donor.donation_count + 1}`}
                />

                <div className="flex flex-wrap gap-2 text-sm">
                    <span className="bg-muted rounded-lg px-3 py-1.5">{screening.category_label}</span>
                    {screening.hospital && <span className="bg-muted rounded-lg px-3 py-1.5">untuk {screening.hospital}</span>}
                    <span className="bg-muted rounded-lg px-3 py-1.5">Skrining layak {formatDateTime(screening.screened_at)}</span>
                </div>

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Kantong</h2>
                    <div className="flex gap-2">
                        <Button type="button" variant={bagMode === 'auto' ? 'default' : 'outline'} onClick={() => setBagMode('auto')}>
                            Nomor otomatis
                        </Button>
                        <Button type="button" variant={bagMode === 'scan' ? 'default' : 'outline'} onClick={() => setBagMode('scan')}>
                            Pindai label kantong
                        </Button>
                    </div>
                    {bagMode === 'auto' ? (
                        <p className="text-muted-foreground text-sm">
                            Nomor kantong dibuat saat disimpan (perkiraan: <span className="font-mono">{nextBagNumber}</span>). Cetak label setelah
                            tersimpan.
                        </p>
                    ) : (
                        <div className="grid gap-2 md:max-w-md">
                            <Label htmlFor="bag_number">Nomor kantong pra-cetak</Label>
                            <ScanInput
                                id="bag_number"
                                value={data.bag_number}
                                onValueChange={(value) => setData('bag_number', value.toUpperCase())}
                                onScan={(code) => setData('bag_number', code.toUpperCase())}
                                submitLabel={null}
                                autoFocus
                            />
                            <InputError message={errors.bag_number} />
                        </div>
                    )}
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="bag_type_id">Jenis kantong *</Label>
                            <NativeSelect id="bag_type_id" value={data.bag_type_id} onChange={(e) => setData('bag_type_id', e.target.value)}>
                                <option value="">Pilih…</option>
                                {bagTypes.map((bag) => (
                                    <option key={bag.id} value={bag.id}>
                                        {bag.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            {bagTypes.length === 0 && (
                                <p className="text-destructive text-xs">
                                    Belum ada jenis kantong. Tambahkan di Pengaturan → Master Data → Jenis Kantong.
                                </p>
                            )}
                            <InputError message={errors.bag_type_id} />
                        </div>
                    </div>
                </section>

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Pengambilan</h2>
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant={data.status === 'completed' ? 'default' : 'outline'}
                            onClick={() => setData('status', 'completed')}
                        >
                            Selesai
                        </Button>
                        <Button
                            type="button"
                            variant={data.status === 'incomplete' ? 'default' : 'outline'}
                            onClick={() => setData('status', 'incomplete')}
                        >
                            Tidak tuntas
                        </Button>
                    </div>
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="started_at">Waktu mulai *</Label>
                            <Input
                                id="started_at"
                                type="datetime-local"
                                value={data.started_at}
                                onChange={(e) => setData('started_at', e.target.value)}
                            />
                            <InputError message={errors.started_at} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="ended_at">Waktu selesai {data.status === 'completed' && '*'}</Label>
                            <Input id="ended_at" type="datetime-local" value={data.ended_at} onChange={(e) => setData('ended_at', e.target.value)} />
                            <InputError message={errors.ended_at} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="volume_ml">Volume {data.status === 'completed' && '*'}</Label>
                            <div className="flex items-center gap-2">
                                <Input
                                    id="volume_ml"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={1000}
                                    value={data.volume_ml}
                                    onChange={(e) => setData('volume_ml', e.target.value)}
                                />
                                <span className="text-muted-foreground text-sm">ml</span>
                            </div>
                            {selectedBag?.attributes?.volume_ml && (
                                <p className="text-muted-foreground text-xs">Kapasitas kantong: {selectedBag.attributes.volume_ml} ml</p>
                            )}
                            <InputError message={errors.volume_ml} />
                        </div>
                    </div>
                    {data.status === 'incomplete' && (
                        <div className="grid gap-2">
                            <Label htmlFor="incomplete_reason">Alasan tidak tuntas *</Label>
                            <Textarea
                                id="incomplete_reason"
                                value={data.incomplete_reason}
                                onChange={(e) => setData('incomplete_reason', e.target.value)}
                                rows={2}
                            />
                            <InputError message={errors.incomplete_reason} />
                        </div>
                    )}
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="collector_id">Petugas pengambil *</Label>
                            <NativeSelect id="collector_id" value={data.collector_id} onChange={(e) => setData('collector_id', e.target.value)}>
                                <option value="">Pilih…</option>
                                {collectors.map((collector) => (
                                    <option key={collector.id} value={collector.id}>
                                        {collector.name} ({collector.employee_number})
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.collector_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="location_type">Lokasi</Label>
                            <NativeSelect id="location_type" value={data.location_type} onChange={(e) => setData('location_type', e.target.value)}>
                                {locationTypes.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {data.location_type !== 'in_house' && (
                            <div className="grid gap-2">
                                <Label htmlFor="location_name">Nama lokasi/kegiatan</Label>
                                <Input id="location_name" value={data.location_name} onChange={(e) => setData('location_name', e.target.value)} />
                                <InputError message={errors.location_name} />
                            </div>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="notes">Catatan</Label>
                        <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} />
                    </div>
                    <InputError message={(errors as Record<string, string | undefined>).screening} />
                </section>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" asChild>
                        <Link href={route('donors.show', donor.id)}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Pengambilan
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
