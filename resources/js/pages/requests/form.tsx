import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type RequestOptions } from '@/types/distribution';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Send, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';

type ItemRow = { component_type_id: string; abo: string; rh: string; quantity: string };

type FormData = {
    hospital_id: string;
    patient_reference: string;
    patient_initials: string;
    patient_gender: string;
    patient_abo: string;
    patient_rh: string;
    ward: string;
    indication: string;
    urgency: string;
    needed_at: string;
    requester_name: string;
    requester_relation: string;
    requester_phone: string;
    notes: string;
    items: ItemRow[];
    attachments: File[];
};

interface Props {
    options: RequestOptions;
    mode: 'internal' | 'portal';
}

const emptyItem: ItemRow = { component_type_id: '', abo: '', rh: '', quantity: '1' };

export default function RequestForm({ options, mode }: Props) {
    const portal = mode === 'portal';
    const breadcrumbs: BreadcrumbItem[] = portal
        ? [
              { title: 'Portal Rumah Sakit', href: '/portal' },
              { title: 'Ajukan Permintaan', href: '/portal/requests/create' },
          ]
        : [
              { title: 'Permintaan Darah', href: '/requests' },
              { title: 'Catat Permintaan', href: '/requests/create' },
          ];

    const { data, setData, post, processing, errors } = useForm<FormData>({
        hospital_id: '',
        patient_reference: '',
        patient_initials: '',
        patient_gender: '',
        patient_abo: '',
        patient_rh: '',
        ward: '',
        indication: '',
        urgency: 'routine',
        needed_at: '',
        requester_name: '',
        requester_relation: '',
        requester_phone: '',
        notes: '',
        items: [{ ...emptyItem }],
        attachments: [],
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const updateItem = (index: number, changes: Partial<ItemRow>) =>
        setData(
            'items',
            data.items.map((item, i) => (i === index ? { ...item, ...changes } : item)),
        );

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(portal ? route('portal.requests.store') : route('requests.store'), { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={portal ? 'Ajukan Permintaan Darah' : 'Catat Permintaan Darah'} />
            <form onSubmit={submit} className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={portal ? 'Ajukan Permintaan Darah' : 'Catat Permintaan Darah'}
                    description="Pengajuan tidak otomatis mengurangi stok. Kantong baru dialokasikan setelah permintaan diverifikasi dan disetujui UDD."
                />

                <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-2">
                    <h2 className="font-semibold md:col-span-2">Pasien</h2>
                    {!portal && (
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="hospital_id">Rumah sakit *</Label>
                            <NativeSelect id="hospital_id" value={data.hospital_id} onChange={(e) => setData('hospital_id', e.target.value)}>
                                <option value="">Pilih rumah sakit…</option>
                                {options.hospitals.map((hospital) => (
                                    <option key={hospital.id} value={hospital.id}>
                                        {hospital.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.hospital_id} />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="patient_reference">No. rekam medis / registrasi RS *</Label>
                        <Input
                            id="patient_reference"
                            value={data.patient_reference}
                            onChange={(e) => setData('patient_reference', e.target.value)}
                            autoComplete="off"
                        />
                        <p className="text-muted-foreground text-xs">Disimpan terenkripsi; tidak perlu menulis nama lengkap pasien.</p>
                        <InputError message={errors.patient_reference} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="patient_initials">Inisial pasien</Label>
                        <Input
                            id="patient_initials"
                            value={data.patient_initials}
                            onChange={(e) => setData('patient_initials', e.target.value)}
                            maxLength={10}
                        />
                        <InputError message={errors.patient_initials} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="patient_gender">Jenis kelamin</Label>
                        <NativeSelect id="patient_gender" value={data.patient_gender} onChange={(e) => setData('patient_gender', e.target.value)}>
                            <option value="">—</option>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </NativeSelect>
                    </div>
                    <div className="grid grid-cols-2 gap-2">
                        <div className="grid gap-2">
                            <Label htmlFor="patient_abo">Gol. darah pasien</Label>
                            <NativeSelect id="patient_abo" value={data.patient_abo} onChange={(e) => setData('patient_abo', e.target.value)}>
                                <option value="">Belum diketahui</option>
                                {options.abo.map((abo) => (
                                    <option key={abo} value={abo}>
                                        {abo}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="patient_rh">Rhesus</Label>
                            <NativeSelect id="patient_rh" value={data.patient_rh} onChange={(e) => setData('patient_rh', e.target.value)}>
                                <option value="">—</option>
                                {options.rh.map((rh) => (
                                    <option key={rh.value} value={rh.value}>
                                        {rh.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="ward">Ruang perawatan</Label>
                        <Input id="ward" value={data.ward} onChange={(e) => setData('ward', e.target.value)} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="urgency">Urgensi *</Label>
                        <NativeSelect id="urgency" value={data.urgency} onChange={(e) => setData('urgency', e.target.value)}>
                            {options.urgencies.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.urgency} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="needed_at">Dibutuhkan pada</Label>
                        <Input id="needed_at" type="datetime-local" value={data.needed_at} onChange={(e) => setData('needed_at', e.target.value)} />
                        <InputError message={errors.needed_at} />
                    </div>
                    <div className="grid gap-2 md:col-span-2">
                        <Label htmlFor="indication">Indikasi / diagnosis klinis</Label>
                        <Textarea id="indication" rows={2} value={data.indication} onChange={(e) => setData('indication', e.target.value)} />
                        <p className="text-muted-foreground text-xs">Hanya dapat dilihat petugas UDD yang berwenang.</p>
                        <InputError message={errors.indication} />
                    </div>
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Kebutuhan darah</h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setData('items', [...data.items, { ...emptyItem }])}
                            disabled={data.items.length >= 10}
                        >
                            <Plus /> Tambah komponen
                        </Button>
                    </div>
                    {data.items.map((item, index) => (
                        <div key={index} className="grid items-end gap-2 rounded-lg border p-3 md:grid-cols-[1fr_100px_110px_90px_auto]">
                            <div className="grid gap-1.5">
                                <Label htmlFor={`item-${index}-type`}>Komponen *</Label>
                                <NativeSelect
                                    id={`item-${index}-type`}
                                    value={item.component_type_id}
                                    onChange={(e) => updateItem(index, { component_type_id: e.target.value })}
                                >
                                    <option value="">Pilih…</option>
                                    {options.components.map((component) => (
                                        <option key={component.id} value={component.id}>
                                            {component.code} — {component.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`item-${index}-abo`}>ABO</Label>
                                <NativeSelect id={`item-${index}-abo`} value={item.abo} onChange={(e) => updateItem(index, { abo: e.target.value })}>
                                    <option value="">—</option>
                                    {options.abo.map((abo) => (
                                        <option key={abo} value={abo}>
                                            {abo}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`item-${index}-rh`}>Rhesus</Label>
                                <NativeSelect id={`item-${index}-rh`} value={item.rh} onChange={(e) => updateItem(index, { rh: e.target.value })}>
                                    <option value="">—</option>
                                    {options.rh.map((rh) => (
                                        <option key={rh.value} value={rh.value}>
                                            {rh.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`item-${index}-qty`}>Kantong *</Label>
                                <Input
                                    id={`item-${index}-qty`}
                                    type="number"
                                    min={1}
                                    max={50}
                                    value={item.quantity}
                                    onChange={(e) => updateItem(index, { quantity: e.target.value })}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Hapus baris"
                                disabled={data.items.length === 1}
                                onClick={() =>
                                    setData(
                                        'items',
                                        data.items.filter((_, i) => i !== index),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                            <div className="md:col-span-5">
                                <InputError
                                    message={
                                        errorFor(`items.${index}.component_type_id`) ??
                                        errorFor(`items.${index}.rh`) ??
                                        errorFor(`items.${index}.quantity`)
                                    }
                                />
                            </div>
                        </div>
                    ))}
                    <InputError message={errors.items} />
                </section>

                <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-2">
                    <h2 className="font-semibold md:col-span-2">Pemohon & dokumen</h2>
                    <div className="grid gap-2">
                        <Label htmlFor="requester_name">Nama pemohon / dokter *</Label>
                        <Input id="requester_name" value={data.requester_name} onChange={(e) => setData('requester_name', e.target.value)} />
                        <InputError message={errors.requester_name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="requester_phone">Telepon {portal ? '*' : ''}</Label>
                        <Input
                            id="requester_phone"
                            type="tel"
                            value={data.requester_phone}
                            onChange={(e) => setData('requester_phone', e.target.value)}
                        />
                        <InputError message={errors.requester_phone} />
                    </div>
                    {!portal && (
                        <div className="grid gap-2">
                            <Label htmlFor="requester_relation">Jabatan / hubungan</Label>
                            <Input
                                id="requester_relation"
                                value={data.requester_relation}
                                onChange={(e) => setData('requester_relation', e.target.value)}
                            />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="attachments">Formulir permintaan / dokumen (maks. 5, PDF/JPG/PNG)</Label>
                        <Input
                            id="attachments"
                            type="file"
                            multiple
                            accept=".pdf,image/png,image/jpeg"
                            onChange={(e) => setData('attachments', Array.from(e.target.files ?? []).slice(0, 5))}
                        />
                        <InputError message={errors.attachments ?? errorFor('attachments.0')} />
                    </div>
                    <div className="grid gap-2 md:col-span-2">
                        <Label htmlFor="notes">Catatan</Label>
                        <Textarea id="notes" rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    </div>
                </section>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? <LoaderCircle className="animate-spin" /> : <Send />}
                        {portal ? 'Kirim ke UDD' : 'Simpan permintaan'}
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <Link href={portal ? route('portal.index') : route('requests.index')}>Batal</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
