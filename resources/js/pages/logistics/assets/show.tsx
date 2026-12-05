import { Info } from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
import AssetFormDialog, { type AssetOptions, type AssetRow, assetStatusTone } from '@/components/logistics/asset-form';
import { type DocFile, DocumentFiles } from '@/components/logistics/logistics-ui';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Save, Upload } from 'lucide-react';
import { useState } from 'react';

type Asset = AssetRow & {
    item: string | null;
    source_document: { id: number; number: string } | null;
    acquisition_cost: number | null;
    notes: string | null;
    values: Record<string, string | number | null>;
};

type AssetEvent = {
    id: number;
    type: string;
    type_label: string;
    event_date: string;
    vendor: string | null;
    cost: number | null;
    borrower: string | null;
    due_at: string | null;
    next_due_at: string | null;
    condition_label: string | null;
    description: string | null;
    user: string | null;
};

interface Props {
    asset: Asset;
    events: AssetEvent[];
    files: DocFile[];
    options: AssetOptions;
    can: { update: boolean };
}

export default function AssetShow({ asset, events, files, options, can }: Props) {
    const [editing, setEditing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Register aset', href: '/logistics/assets' },
        { title: asset.code, href: route('logistics.assets.show', asset.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${asset.code} — ${asset.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={asset.name}
                    description={asset.code}
                    actions={
                        can.update && (
                            <Button variant="outline" onClick={() => setEditing(true)}>
                                <Pencil /> Ubah data
                            </Button>
                        )
                    }
                />
                <div className="grid gap-4 lg:grid-cols-[1fr_380px]">
                    <div className="grid content-start gap-4">
                        <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                            <Info label="Status">
                                <StatusBadge label={asset.status_label} tone={assetStatusTone(asset.status)} />
                            </Info>
                            <Info label="Kondisi">{asset.condition_label}</Info>
                            <Info label="Kategori">{asset.category}</Info>
                            <Info label="Merek / model">{[asset.brand, asset.model].filter(Boolean).join(' / ') || null}</Info>
                            <Info label="Nomor seri">{asset.serial_no}</Info>
                            <Info label="Barang terkait">{asset.item}</Info>
                            <Info label="Perolehan">
                                {asset.acquired_at ? formatDate(asset.acquired_at) : null}
                                {asset.acquisition_cost !== null && ` · ${formatCurrency(asset.acquisition_cost)}`}
                            </Info>
                            <Info label="Sumber">
                                {asset.source_document && (
                                    <Link href={route('logistics.documents.show', asset.source_document.id)} className="font-mono hover:underline">
                                        {asset.source_document.number}
                                    </Link>
                                )}
                            </Info>
                            <Info label="Lokasi / penanggung jawab">{[asset.location, asset.responsible].filter(Boolean).join(' · ') || null}</Info>
                            <Info label="Pemeliharaan berikutnya">
                                <span className={asset.maintenance_due ? 'font-semibold text-amber-700' : undefined}>
                                    {asset.next_maintenance_at ? formatDate(asset.next_maintenance_at) : null}
                                </span>
                            </Info>
                            {asset.status === 'loaned' && (
                                <Info label="Dipinjam">
                                    <span className={asset.loan_overdue ? 'font-semibold text-red-700' : undefined}>
                                        {asset.borrower} · kembali {formatDate(asset.loan_due_at)}
                                    </span>
                                </Info>
                            )}
                            {asset.notes && (
                                <div className="md:col-span-3">
                                    <Info label="Catatan">{asset.notes}</Info>
                                </div>
                            )}
                        </dl>
                        <section className="grid gap-3 rounded-xl border p-5">
                            <h2 className="font-semibold">Riwayat</h2>
                            {events.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Belum ada riwayat.</p>
                            ) : (
                                <ul className="grid gap-3">
                                    {events.map((event) => (
                                        <li key={event.id} className="grid gap-0.5 border-b pb-2 text-sm last:border-0">
                                            <span className="font-medium">
                                                {event.type_label} · {formatDate(event.event_date)}
                                            </span>
                                            <span className="text-muted-foreground text-xs">
                                                {[
                                                    event.vendor,
                                                    event.cost !== null && formatCurrency(event.cost),
                                                    event.borrower && `Peminjam ${event.borrower}`,
                                                    event.due_at && `kembali ${formatDate(event.due_at)}`,
                                                    event.next_due_at && `berikutnya ${formatDate(event.next_due_at)}`,
                                                    event.condition_label,
                                                    event.user,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                            {event.description && <span className="whitespace-pre-line">{event.description}</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section className="grid gap-3 rounded-xl border p-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Berkas (foto, sertifikat kalibrasi, berita acara)</h2>
                                {can.update && <AssetUpload assetId={asset.id} kinds={options.file_kinds} />}
                            </div>
                            <DocumentFiles files={files} />
                        </section>
                    </div>
                    {can.update && <EventForm asset={asset} options={options} />}
                </div>
            </div>
            {editing && <AssetFormDialog options={options} assetId={asset.id} values={asset.values} onClose={() => setEditing(false)} />}
        </AppLayout>
    );
}

function EventForm({ asset, options }: { asset: Asset; options: AssetOptions }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        type: asset.status === 'loaned' ? 'return' : 'maintenance',
        event_date: new Date().toISOString().slice(0, 10),
        vendor_id: '',
        cost: '',
        borrower: '',
        due_at: '',
        next_due_at: '',
        condition: '',
        finished: true as boolean,
        work_unit_id: '',
        warehouse_id: '',
        responsible_user_id: '',
        description: '',
    });
    const errorBag = errors as Record<string, string>;
    const service = ['maintenance', 'repair', 'calibration'].includes(data.type);

    return (
        <form
            className="grid content-start gap-3 rounded-xl border p-5"
            onSubmit={(event) => {
                event.preventDefault();
                post(route('logistics.assets.events.store', asset.id), {
                    preserveScroll: true,
                    onSuccess: () => reset('cost', 'borrower', 'due_at', 'next_due_at', 'description'),
                });
            }}
        >
            <h2 className="font-semibold">Catat riwayat</h2>
            <div className="grid gap-1.5">
                <Label htmlFor="ev-type">Jenis</Label>
                <NativeSelect id="ev-type" value={data.type} onChange={(e) => setData('type', e.target.value)}>
                    {Object.entries(options.events).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
                <InputError message={errorBag.type} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ev-date">Tanggal</Label>
                <Input id="ev-date" type="date" value={data.event_date} onChange={(e) => setData('event_date', e.target.value)} />
                <InputError message={errorBag.event_date} />
            </div>
            {service && (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-vendor">Vendor/teknisi</Label>
                        <NativeSelect id="ev-vendor" value={data.vendor_id} onChange={(e) => setData('vendor_id', e.target.value)}>
                            <option value="">Internal</option>
                            {options.vendors.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-cost">Biaya (Rp)</Label>
                        <Input id="ev-cost" type="number" min="0" step="any" value={data.cost} onChange={(e) => setData('cost', e.target.value)} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-next">Jadwal berikutnya</Label>
                        <Input id="ev-next" type="date" value={data.next_due_at} onChange={(e) => setData('next_due_at', e.target.value)} />
                        <InputError message={errorBag.next_due_at} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={data.finished} onCheckedChange={(checked) => setData('finished', checked === true)} />
                        Selesai (aset kembali dapat dipakai)
                    </label>
                </>
            )}
            {data.type === 'loan' && (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-borrower">Peminjam (nama/unit)</Label>
                        <Input id="ev-borrower" value={data.borrower} onChange={(e) => setData('borrower', e.target.value)} />
                        <InputError message={errorBag.borrower} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-due">Batas kembali</Label>
                        <Input id="ev-due" type="date" value={data.due_at} onChange={(e) => setData('due_at', e.target.value)} />
                        <InputError message={errorBag.due_at} />
                    </div>
                </>
            )}
            {data.type === 'assignment' && (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-unit">Unit pemakai</Label>
                        <NativeSelect id="ev-unit" value={data.work_unit_id} onChange={(e) => setData('work_unit_id', e.target.value)}>
                            <option value="">—</option>
                            {options.work_units.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ev-user">Penanggung jawab</Label>
                        <NativeSelect id="ev-user" value={data.responsible_user_id} onChange={(e) => setData('responsible_user_id', e.target.value)}>
                            <option value="">—</option>
                            {options.users.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </>
            )}
            {['return', 'condition', ...(service ? [data.type] : [])].includes(data.type) && (
                <div className="grid gap-1.5">
                    <Label htmlFor="ev-cond">Kondisi</Label>
                    <NativeSelect id="ev-cond" value={data.condition} onChange={(e) => setData('condition', e.target.value)}>
                        <option value="">Tidak berubah</option>
                        {Object.entries(options.conditions).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            )}
            <div className="grid gap-1.5">
                <Label htmlFor="ev-desc">{data.type === 'disposal' ? 'Alasan penghapusan *' : 'Keterangan'}</Label>
                <Textarea id="ev-desc" rows={3} value={data.description} onChange={(e) => setData('description', e.target.value)} />
                <InputError message={errorBag.description} />
            </div>
            <Button type="submit" disabled={processing} variant={data.type === 'disposal' ? 'destructive' : 'default'}>
                {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
            </Button>
        </form>
    );
}

function AssetUpload({ assetId, kinds }: { assetId: number; kinds: Record<string, string> }) {
    const { data, setData, post, processing, errors } = useForm({ file: null as File | null, kind: 'evidence' });

    return (
        <form
            className="flex flex-wrap items-center gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                post(route('logistics.assets.files.store', assetId), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: () => setData('file', null),
                });
            }}
        >
            <NativeSelect value={data.kind} onChange={(e) => setData('kind', e.target.value)} aria-label="Jenis berkas" className="w-40">
                {Object.entries(kinds).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </NativeSelect>
            <Input
                type="file"
                accept=".pdf,image/png,image/jpeg"
                className="w-52"
                aria-label="Berkas"
                onChange={(e) => setData('file', e.target.files?.[0] ?? null)}
            />
            <Button type="submit" size="sm" variant="outline" disabled={processing || !data.file}>
                <Upload /> Unggah
            </Button>
            <InputError message={errors.file} />
        </form>
    );
}
