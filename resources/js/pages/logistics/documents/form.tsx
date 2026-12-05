import InputError from '@/components/input-error';
import {
    type DocumentLine,
    type DocumentOptions,
    type DocumentRow,
    ItemSelect,
    type LotOption,
    LotSelect,
    qty,
} from '@/components/logistics/logistics-ui';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Save, Trash2 } from 'lucide-react';
import { type FormEventHandler, useMemo } from 'react';

type FormLine = {
    item_id: number | '';
    quantity: string;
    unit_price: string;
    tax_percent: string;
    batch_no: string;
    expiry_date: string;
    serial_no: string;
    lot_id: number | '';
    condition: string;
    note: string;
    source_line_id: number | null;
    max?: number | null;
};

type FormData = {
    type: string;
    emergency: boolean;
    document_date: string;
    parent_id: number | '';
    vendor_id: string;
    warehouse_id: string;
    target_warehouse_id: string;
    work_unit_id: string;
    category_id: string;
    needed_by: string;
    expected_at: string;
    reference_number: string;
    invoice_number: string;
    reason_type: string;
    recipient_name: string;
    purpose: string;
    notes: string;
    file: File | null;
    lines: FormLine[];
};

interface Props {
    type: string;
    typeLabel: string;
    emergency: boolean;
    document:
        | (DocumentRow & {
              lines: DocumentLine[];
              vendor_id: number | null;
              parent_id: number | null;
              expected_at: string | null;
              notes: string | null;
          })
        | null;
    parent: (DocumentRow & { vendor_id: number | null; lines: DocumentLine[] }) | null;
    options: DocumentOptions;
    lots: LotOption[];
}

const emptyLine = (): FormLine => ({
    item_id: '',
    quantity: '',
    unit_price: '',
    tax_percent: '',
    batch_no: '',
    expiry_date: '',
    serial_no: '',
    lot_id: '',
    condition: 'good',
    note: '',
    source_line_id: null,
});

const today = () => new Date().toISOString().slice(0, 10);

export default function DocumentForm({ type, typeLabel, emergency, document, parent, options, lots }: Props) {
    const outbound = ['transfer', 'vendor_return', 'writeoff'].includes(type) || (type === 'issue_request' && emergency);
    const inbound = ['goods_receipt', 'unit_return'].includes(type);
    const priced = ['purchase_request', 'purchase_order', 'goods_receipt'].includes(type);
    const needsWarehouse = outbound || inbound || type === 'opname';

    const initialLines = (): FormLine[] => {
        if (document) {
            return document.lines.map((line) => ({
                ...emptyLine(),
                item_id: line.item_id,
                quantity: String(line.quantity),
                unit_price: line.unit_price === null ? '' : String(line.unit_price),
                tax_percent: line.tax_percent === null ? '' : String(line.tax_percent),
                note: line.note ?? '',
            }));
        }

        if (parent) {
            return parent.lines
                .filter((line) => parent.type !== 'purchase_order' || (line.remaining ?? 0) > 0)
                .map((line) => ({
                    ...emptyLine(),
                    item_id: line.item_id,
                    quantity: String(parent.type === 'purchase_order' ? (line.remaining ?? line.quantity) : line.quantity),
                    unit_price: line.unit_price === null ? '' : String(line.unit_price),
                    tax_percent: line.tax_percent === null ? '' : String(line.tax_percent),
                    source_line_id: parent.type === 'purchase_order' ? line.id : null,
                    max: parent.type === 'purchase_order' ? line.remaining : null,
                }));
        }

        return type === 'opname' ? [] : [emptyLine()];
    };

    const { data, setData, post, put, processing, errors, transform } = useForm<FormData>({
        type,
        emergency,
        document_date: today(),
        parent_id: document?.parent_id ?? parent?.id ?? '',
        vendor_id: String(document?.vendor_id ?? parent?.vendor_id ?? ''),
        warehouse_id: inbound ? String(options.items.find((item) => item.id === initialLines()[0]?.item_id)?.default_warehouse_id ?? '') : '',
        target_warehouse_id: '',
        work_unit_id: String(options.default_work_unit_id ?? ''),
        category_id: '',
        needed_by: '',
        expected_at: document?.expected_at ?? '',
        reference_number: '',
        invoice_number: '',
        reason_type: '',
        recipient_name: '',
        purpose: document?.purpose ?? '',
        notes: document?.notes ?? '',
        file: null,
        lines: initialLines(),
    });

    const errorBag = errors as Record<string, string>;
    const items = useMemo(() => new Map(options.items.map((item) => [item.id, item])), [options.items]);
    const total = data.lines.reduce(
        (sum, line) => sum + Number(line.quantity || 0) * Number(line.unit_price || 0) * (1 + Number(line.tax_percent || 0) / 100),
        0,
    );
    const lockedLines = parent?.type === 'purchase_order';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: typeLabel, href: route('logistics.documents.index', { type }) },
        { title: document ? document.number : 'Baru', href: '#' },
    ];

    const updateLine = (index: number, changes: Partial<FormLine>) =>
        setData(
            'lines',
            data.lines.map((line, i) => (i === index ? { ...line, ...changes } : line)),
        );

    const changeWarehouse = (value: string) => {
        setData((current) => ({ ...current, warehouse_id: value, lines: current.lines.map((line) => ({ ...line, lot_id: '' as const })) }));

        if (outbound && value) {
            router.reload({ only: ['lots'], data: { warehouse_id: value } });
        }
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            emergency: current.emergency ? 1 : 0,
            parent_id: current.parent_id || null,
            lines: current.lines.map((line) => ({
                item_id: line.item_id,
                quantity: line.quantity,
                unit_price: priced ? line.unit_price : null,
                tax_percent: type === 'purchase_order' ? line.tax_percent : null,
                batch_no: inbound ? line.batch_no : null,
                expiry_date: inbound ? line.expiry_date : null,
                serial_no: inbound ? line.serial_no : null,
                lot_id: outbound ? line.lot_id || null : null,
                condition: type === 'unit_return' || type === 'goods_receipt' ? line.condition : null,
                source_line_id: line.source_line_id,
                note: line.note,
            })),
        }));

        if (document) {
            put(route('logistics.documents.update', document.id));
        } else {
            post(route('logistics.documents.store'), { forceFormData: data.file !== null });
        }
    };

    const warehouseSelect = (label: string, field: 'warehouse_id' | 'target_warehouse_id') => (
        <div className="grid gap-1.5">
            <Label htmlFor={field}>{label}</Label>
            <NativeSelect
                id={field}
                value={data[field]}
                onChange={(e) => (field === 'warehouse_id' ? changeWarehouse(e.target.value) : setData(field, e.target.value))}
                required
            >
                <option value="">Pilih gudang…</option>
                {options.warehouses.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </NativeSelect>
            <InputError message={errorBag[field]} />
        </div>
    );

    const unitSelect = (
        <div className="grid gap-1.5">
            <Label htmlFor="work_unit_id">Unit</Label>
            <NativeSelect id="work_unit_id" value={data.work_unit_id} onChange={(e) => setData('work_unit_id', e.target.value)}>
                <option value="">—</option>
                {options.work_units.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </NativeSelect>
            <InputError message={errorBag.work_unit_id} />
        </div>
    );

    const vendorSelect = (
        <div className="grid gap-1.5">
            <Label htmlFor="vendor_id">Vendor</Label>
            <NativeSelect
                id="vendor_id"
                value={data.vendor_id}
                onChange={(e) => setData('vendor_id', e.target.value)}
                disabled={lockedLines}
                required
            >
                <option value="">Pilih vendor…</option>
                {options.vendors.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </NativeSelect>
            <InputError message={errorBag.vendor_id} />
        </div>
    );

    const textField = (field: 'reference_number' | 'invoice_number' | 'recipient_name', label: string, required = false) => (
        <div className="grid gap-1.5">
            <Label htmlFor={field}>{label}</Label>
            <Input id={field} value={data[field]} onChange={(e) => setData(field, e.target.value)} required={required} />
            <InputError message={errorBag[field]} />
        </div>
    );

    const dateField = (field: 'document_date' | 'needed_by' | 'expected_at', label: string) => (
        <div className="grid gap-1.5">
            <Label htmlFor={field}>{label}</Label>
            <Input id={field} type="date" value={data[field]} onChange={(e) => setData(field, e.target.value)} />
            <InputError message={errorBag[field]} />
        </div>
    );

    const purposeLabel: Record<string, string> = {
        purchase_request: 'Keperluan/justifikasi',
        purchase_order: 'Keterangan',
        issue_request: 'Keperluan/kegiatan',
        transfer: 'Keterangan',
        vendor_return: 'Alasan retur',
        unit_return: 'Alasan retur',
        writeoff: 'Kronologi/keterangan',
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={document ? `Ubah ${document.number}` : typeLabel} />
            <form onSubmit={submit} className="flex max-w-6xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={emergency ? 'Pengeluaran Darurat' : document ? `Ubah ${document.number}` : typeLabel}
                    description={
                        emergency
                            ? 'Barang langsung dikeluarkan dan wajib disahkan pejabat berwenang menyusul.'
                            : type === 'goods_receipt'
                              ? 'Barang masuk status menunggu pemeriksaan dan belum menambah stok sampai diperiksa.'
                              : type === 'opname'
                                ? 'Daftar hitung diambil dari saldo sistem saat opname dimulai. Gudang dibekukan sampai opname disahkan atau dibatalkan.'
                                : undefined
                    }
                />

                {parent && (
                    <p className="rounded-lg border px-4 py-2 text-sm">
                        Berdasarkan {parent.type_label}{' '}
                        <Link href={route('logistics.documents.show', parent.id)} className="font-mono font-semibold hover:underline">
                            {parent.number}
                        </Link>
                        {parent.vendor && ` · ${parent.vendor}`}
                    </p>
                )}

                <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                    {['purchase_request', 'unit_return'].includes(type) && unitSelect}
                    {type === 'issue_request' && unitSelect}
                    {['purchase_order', 'vendor_return'].includes(type) && vendorSelect}
                    {type === 'goods_receipt' && !parent && vendorSelect}
                    {needsWarehouse && warehouseSelect(type === 'transfer' ? 'Gudang asal' : 'Gudang', 'warehouse_id')}
                    {type === 'transfer' && warehouseSelect('Gudang tujuan', 'target_warehouse_id')}
                    {['purchase_order', 'goods_receipt', 'transfer', 'vendor_return', 'unit_return', 'writeoff'].includes(type) &&
                        dateField('document_date', 'Tanggal dokumen')}
                    {(type === 'purchase_request' || (type === 'issue_request' && !emergency)) && dateField('needed_by', 'Dibutuhkan tanggal')}
                    {type === 'purchase_order' && dateField('expected_at', 'Perkiraan barang datang')}
                    {type === 'goods_receipt' && textField('reference_number', 'Nomor surat jalan')}
                    {type === 'goods_receipt' && textField('invoice_number', 'Nomor faktur')}
                    {type === 'vendor_return' && textField('reference_number', 'Nomor dokumen retur')}
                    {emergency && textField('recipient_name', 'Nama penerima', true)}
                    {type === 'writeoff' && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="reason_type">Jenis kejadian</Label>
                            <NativeSelect id="reason_type" value={data.reason_type} onChange={(e) => setData('reason_type', e.target.value)} required>
                                <option value="">Pilih…</option>
                                {Object.entries(options.writeoff_reasons).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errorBag.reason_type} />
                        </div>
                    )}
                    {type === 'opname' && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="category_id">Kategori (opsional)</Label>
                            <NativeSelect id="category_id" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)}>
                                <option value="">Semua barang di gudang</option>
                                {options.categories.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    {purposeLabel[type] && (
                        <div className="grid gap-1.5 md:col-span-3">
                            <Label htmlFor="purpose">{purposeLabel[type]}</Label>
                            <Textarea id="purpose" rows={2} value={data.purpose} onChange={(e) => setData('purpose', e.target.value)} />
                            <InputError message={errorBag.purpose} />
                        </div>
                    )}
                    {['goods_receipt', 'writeoff'].includes(type) && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="file">{type === 'goods_receipt' ? 'Foto/scan surat jalan' : 'Foto/bukti'}</Label>
                            <Input
                                id="file"
                                type="file"
                                accept=".pdf,image/png,image/jpeg"
                                onChange={(e) => setData('file', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={errorBag.file} />
                        </div>
                    )}
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="notes">Catatan</Label>
                        <Input id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    </div>
                </section>

                {type !== 'opname' && (
                    <section className="grid gap-3 rounded-xl border p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">Daftar barang</h2>
                            {!lockedLines && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setData('lines', [...data.lines, emptyLine()])}
                                    disabled={data.lines.length >= 100}
                                >
                                    <Plus /> Tambah baris
                                </Button>
                            )}
                        </div>
                        {outbound && !data.warehouse_id && (
                            <p className="text-muted-foreground text-sm">Pilih gudang untuk melihat batch yang tersedia.</p>
                        )}
                        <InputError message={errorBag.lines} />
                        <div className="grid gap-3">
                            {data.lines.map((line, index) => {
                                const item = line.item_id ? items.get(line.item_id) : undefined;
                                const lineError = (field: string) => errorBag[`lines.${index}.${field}`];

                                return (
                                    <div key={index} className="grid gap-3 rounded-lg border p-3 md:grid-cols-12">
                                        <div className="grid gap-1 md:col-span-5">
                                            <Label className="text-xs">Barang</Label>
                                            <ItemSelect
                                                items={options.items}
                                                value={line.item_id}
                                                disabled={lockedLines}
                                                onChange={(value) => updateLine(index, { item_id: value, lot_id: '' })}
                                            />
                                            <InputError message={lineError('item_id')} />
                                        </div>
                                        <div className="grid gap-1 md:col-span-2">
                                            <Label className="text-xs">Jumlah {item?.unit ? `(${item.unit})` : ''}</Label>
                                            <Input
                                                type="number"
                                                inputMode="decimal"
                                                min="0"
                                                step="any"
                                                value={line.quantity}
                                                onChange={(e) => updateLine(index, { quantity: e.target.value })}
                                                aria-label="Jumlah"
                                                required
                                            />
                                            {line.max !== undefined && line.max !== null && (
                                                <span className="text-muted-foreground text-[11px]">Sisa PO {qty(line.max)}</span>
                                            )}
                                            <InputError message={lineError('quantity')} />
                                        </div>
                                        {priced && (
                                            <div className="grid gap-1 md:col-span-2">
                                                <Label className="text-xs">{type === 'purchase_request' ? 'Perkiraan harga' : 'Harga satuan'}</Label>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={line.unit_price}
                                                    onChange={(e) => updateLine(index, { unit_price: e.target.value })}
                                                    aria-label="Harga satuan"
                                                />
                                                <InputError message={lineError('unit_price')} />
                                            </div>
                                        )}
                                        {type === 'purchase_order' && (
                                            <div className="grid gap-1 md:col-span-1">
                                                <Label className="text-xs">Pajak %</Label>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="any"
                                                    value={line.tax_percent}
                                                    onChange={(e) => updateLine(index, { tax_percent: e.target.value })}
                                                    aria-label="Pajak"
                                                />
                                            </div>
                                        )}
                                        {outbound && (
                                            <div className="grid gap-1 md:col-span-3">
                                                <Label className="text-xs">Batch</Label>
                                                <LotSelect
                                                    lots={lots}
                                                    itemId={line.item_id}
                                                    value={line.lot_id}
                                                    onChange={(value) => updateLine(index, { lot_id: value })}
                                                />
                                                <InputError message={lineError('lot_id')} />
                                            </div>
                                        )}
                                        {inbound && (
                                            <>
                                                <div className="grid gap-1 md:col-span-2">
                                                    <Label className="text-xs">Batch/lot{item?.track_batch ? ' *' : ''}</Label>
                                                    <Input
                                                        value={line.batch_no}
                                                        onChange={(e) => updateLine(index, { batch_no: e.target.value })}
                                                        aria-label="Batch"
                                                    />
                                                    <InputError message={lineError('batch_no')} />
                                                </div>
                                                <div className="grid gap-1 md:col-span-2">
                                                    <Label className="text-xs">Kedaluwarsa{item?.track_expiry ? ' *' : ''}</Label>
                                                    <Input
                                                        type="date"
                                                        value={line.expiry_date}
                                                        onChange={(e) => updateLine(index, { expiry_date: e.target.value })}
                                                        aria-label="Kedaluwarsa"
                                                    />
                                                    <InputError message={lineError('expiry_date')} />
                                                </div>
                                                {item?.track_serial && (
                                                    <div className="grid gap-1 md:col-span-2">
                                                        <Label className="text-xs">Nomor seri *</Label>
                                                        <Input
                                                            value={line.serial_no}
                                                            onChange={(e) => updateLine(index, { serial_no: e.target.value })}
                                                            aria-label="Nomor seri"
                                                        />
                                                        <InputError message={lineError('serial_no')} />
                                                    </div>
                                                )}
                                                <div className="grid gap-1 md:col-span-2">
                                                    <Label className="text-xs">Kondisi</Label>
                                                    <NativeSelect
                                                        value={line.condition}
                                                        onChange={(e) => updateLine(index, { condition: e.target.value })}
                                                        aria-label="Kondisi"
                                                    >
                                                        {Object.entries(options.conditions).map(([value, label]) => (
                                                            <option key={value} value={value}>
                                                                {label}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                </div>
                                            </>
                                        )}
                                        <div className="grid gap-1 md:col-span-4">
                                            <Label className="text-xs">Catatan</Label>
                                            <Input
                                                value={line.note}
                                                onChange={(e) => updateLine(index, { note: e.target.value })}
                                                aria-label="Catatan baris"
                                            />
                                        </div>
                                        {!lockedLines && data.lines.length > 1 && (
                                            <div className="flex items-end md:col-span-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Hapus baris"
                                                    onClick={() =>
                                                        setData(
                                                            'lines',
                                                            data.lines.filter((_, i) => i !== index),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                        {priced && total > 0 && (
                            <p className="text-right text-sm">
                                Total{type === 'purchase_order' ? ' (termasuk pajak)' : ''}: <strong>{formatCurrency(total)}</strong>
                            </p>
                        )}
                    </section>
                )}

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? <LoaderCircle className="animate-spin" /> : <Save />}
                        {type === 'opname' ? 'Mulai opname' : emergency ? 'Keluarkan sekarang' : document ? 'Simpan perubahan' : 'Simpan'}
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <Link href={document ? route('logistics.documents.show', document.id) : route('logistics.documents.index', { type })}>
                            Batal
                        </Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
