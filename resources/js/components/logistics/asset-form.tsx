import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { LoaderCircle, Save } from 'lucide-react';

export type AssetOptions = {
    categories: Array<{ id: number; name: string }>;
    items: Array<{ id: number; code: string; name: string }>;
    warehouses: Array<{ id: number; name: string }>;
    work_units: Array<{ id: number; name: string }>;
    users: Array<{ id: number; name: string }>;
    vendors: Array<{ id: number; name: string }>;
    receipts: Array<{ id: number; number: string }>;
    statuses: Record<string, string>;
    conditions: Record<string, string>;
    events: Record<string, string>;
    file_kinds: Record<string, string>;
};

export type AssetRow = {
    id: number;
    code: string;
    name: string;
    category: string | null;
    brand: string | null;
    model: string | null;
    serial_no: string | null;
    acquired_at: string | null;
    location: string | null;
    responsible: string | null;
    condition: string;
    condition_label: string;
    status: string;
    status_label: string;
    borrower: string | null;
    loan_due_at: string | null;
    loan_overdue: boolean;
    next_maintenance_at: string | null;
    maintenance_due: boolean;
} & Record<string, unknown>;

export const assetStatusTone = (status: string) =>
    ({ available: 'success', in_use: 'info', loaned: 'warning', maintenance: 'warning', disposed: 'neutral' })[status] as
        | 'success'
        | 'info'
        | 'warning'
        | 'neutral';

type Values = Record<string, string | number | null>;

/** Formulir daftar/ubah aset (dipakai halaman daftar dan detail). */
export default function AssetFormDialog({
    options,
    assetId,
    values,
    onClose,
}: {
    options: AssetOptions;
    assetId?: number;
    values?: Values;
    onClose: () => void;
}) {
    const field = (key: string) => (values?.[key] === null || values?.[key] === undefined ? '' : String(values[key]));
    const { data, setData, post, put, processing, errors } = useForm({
        code: '',
        name: field('name'),
        category_id: field('category_id'),
        logistic_item_id: field('logistic_item_id'),
        brand: field('brand'),
        model: field('model'),
        serial_no: field('serial_no'),
        acquired_at: field('acquired_at'),
        acquisition_cost: field('acquisition_cost'),
        source_document_id: '',
        warehouse_id: field('warehouse_id'),
        work_unit_id: field('work_unit_id'),
        responsible_user_id: field('responsible_user_id'),
        condition: field('condition') || 'good',
        next_maintenance_at: field('next_maintenance_at'),
        notes: field('notes'),
    });
    const errorBag = errors as Record<string, string>;
    const select = (key: keyof typeof data, label: string, list: Array<{ id: number; name?: string; number?: string; code?: string }>) => (
        <div className="grid gap-1.5">
            <Label htmlFor={`a-${key}`}>{label}</Label>
            <NativeSelect id={`a-${key}`} value={String(data[key])} onChange={(e) => setData(key, e.target.value)}>
                <option value="">—</option>
                {list.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.number ?? (item.code ? `${item.code} — ${item.name}` : item.name)}
                    </option>
                ))}
            </NativeSelect>
            <InputError message={errorBag[key]} />
        </div>
    );
    const text = (key: keyof typeof data, label: string, type = 'text') => (
        <div className="grid gap-1.5">
            <Label htmlFor={`a-${key}`}>{label}</Label>
            <Input
                id={`a-${key}`}
                type={type}
                step={type === 'number' ? 'any' : undefined}
                value={String(data[key])}
                onChange={(e) => setData(key, e.target.value)}
            />
            <InputError message={errorBag[key]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (assetId) {
                            put(route('logistics.assets.update', assetId), { preserveScroll: true, onSuccess: onClose });
                        } else {
                            post(route('logistics.assets.store'));
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{assetId ? 'Ubah data aset' : 'Daftarkan aset'}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {!assetId && text('code', 'Kode aset (kosong = otomatis)')}
                        {text('name', 'Nama aset *')}
                        {select('category_id', 'Kategori', options.categories)}
                        {select('logistic_item_id', 'Barang terkait', options.items)}
                        {text('brand', 'Merek')}
                        {text('model', 'Model/tipe')}
                        {text('serial_no', 'Nomor seri')}
                        {text('acquired_at', 'Tanggal perolehan', 'date')}
                        {text('acquisition_cost', 'Nilai perolehan (Rp)', 'number')}
                        {!assetId && select('source_document_id', 'Dari penerimaan', options.receipts)}
                        {select('warehouse_id', 'Lokasi gudang', options.warehouses)}
                        {select('work_unit_id', 'Unit pemakai', options.work_units)}
                        {select('responsible_user_id', 'Penanggung jawab', options.users)}
                        <div className="grid gap-1.5">
                            <Label htmlFor="a-condition">Kondisi *</Label>
                            <NativeSelect id="a-condition" value={data.condition} onChange={(e) => setData('condition', e.target.value)}>
                                {Object.entries(options.conditions).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {text('next_maintenance_at', 'Jadwal pemeliharaan berikutnya', 'date')}
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="a-notes">Catatan</Label>
                            <Textarea id="a-notes" rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
