import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Field = {
    name: string;
    label: string;
    type: 'text' | 'number' | 'select' | 'textarea' | 'checkbox';
    required?: boolean;
    wide?: boolean;
    options?: Array<{ value: string; label: string }>;
};
type Row = { id: number; values: Record<string, string | boolean>; summary: string[]; is_active: boolean } & Record<string, unknown>;

interface Props {
    master: 'items' | 'vendors' | 'warehouses';
    masters: Array<{ key: string; label: string }>;
    records: Paginated<Row>;
    fields: Field[];
    query: TableQuery;
    categories: Array<{ id: number; name: string }>;
    can: { create: boolean; update: boolean; delete: boolean; manageReference: boolean };
}

const titles = { items: 'Master barang', vendors: 'Vendor/pemasok', warehouses: 'Gudang & lokasi' };

export default function LogisticMasters({ master, masters, records, fields, query, categories, can }: Props) {
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const pageErrors = usePage().props.errors as Record<string, string>;
    const [filters, setFilters] = useState({ active: String(query.active ?? ''), category_id: String(query.category_id ?? '') });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Logistik', href: '/logistics' },
        { title: titles[master], href: route('logistics.masters.index', master) },
    ];

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            header: 'Nama',
            sortable: true,
            cell: (row) => (
                <div className="grid">
                    <span className="font-medium">{String(row.values.name)}</span>
                    <span className="text-muted-foreground font-mono text-xs">{String(row.values.code)}</span>
                </div>
            ),
        },
        {
            key: 'summary',
            header: 'Keterangan',
            cell: (row) => <span className="text-muted-foreground text-sm">{row.summary.join(' · ') || '—'}</span>,
        },
        {
            key: 'active',
            header: 'Status',
            cell: (row) => <StatusBadge label={row.is_active ? 'Aktif' : 'Nonaktif'} tone={row.is_active ? 'success' : 'neutral'} />,
        },
        {
            key: 'actions',
            header: '',
            cell: (row) => (
                <div className="flex justify-end gap-1">
                    {can.update && (
                        <Button variant="ghost" size="icon" aria-label="Ubah" onClick={() => setEditing(row)}>
                            <Pencil />
                        </Button>
                    )}
                    {can.delete && (
                        <Button variant="ghost" size="icon" aria-label="Hapus" onClick={() => setDeleting(row)}>
                            <Trash2 />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titles[master]} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={titles[master]}
                    description={
                        master === 'items'
                            ? 'Stok minimum dipakai untuk peringatan. Aktifkan pelacakan batch/kedaluwarsa untuk reagen, BMHP, dan kantong darah.'
                            : 'Data yang sudah dipakai transaksi tidak dapat dihapus; nonaktifkan bila tidak dipakai lagi.'
                    }
                    actions={
                        <>
                            {master === 'items' && can.manageReference && (
                                <Button variant="outline" asChild>
                                    <Link href={route('settings.master-data.index', 'logistic-categories')}>Kategori & satuan</Link>
                                </Button>
                            )}
                            {can.create && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus /> Tambah
                                </Button>
                            )}
                        </>
                    }
                />
                <nav className="flex gap-1 border-b">
                    {masters.map((item) => (
                        <Link
                            key={item.key}
                            href={route('logistics.masters.index', item.key)}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                master === item.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Kode atau nama…"
                    onSearch={(search) =>
                        router.get(route('logistics.masters.index', master), { ...filters, search, page: 1 }, { preserveState: true, replace: true })
                    }
                    onReset={() => router.get(route('logistics.masters.index', master))}
                >
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="m-active">Status</Label>
                        <NativeSelect id="m-active" value={filters.active} onChange={(e) => setFilters({ ...filters, active: e.target.value })}>
                            <option value="">Semua</option>
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </NativeSelect>
                    </div>
                    {master === 'items' && (
                        <div className="grid gap-1.5 md:w-48">
                            <Label htmlFor="m-cat">Kategori</Label>
                            <NativeSelect
                                id="m-cat"
                                value={filters.category_id}
                                onChange={(e) => setFilters({ ...filters, category_id: e.target.value })}
                            >
                                <option value="">Semua</option>
                                {categories.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                </FilterBar>
                <InputError message={pageErrors.delete} />
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada data" />
            </div>
            {editing && <MasterDialog master={master} fields={fields} row={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title="Hapus data?"
                description="Data yang sudah dipakai transaksi akan ditolak; nonaktifkan saja."
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('logistics.masters.destroy', [master, deleting.id]), {
                        preserveScroll: true,
                        onFinish: () => setDeleting(null),
                    })
                }
            />
        </AppLayout>
    );
}

function MasterDialog({ master, fields, row, onClose }: { master: string; fields: Field[]; row: Row | null; onClose: () => void }) {
    const initial = Object.fromEntries(
        fields.map((field) => [
            field.name,
            row ? row.values[field.name] : field.type === 'checkbox' ? field.name === 'is_active' : field.name === 'min_stock' ? '0' : '',
        ]),
    );
    const { data, setData, post, put, processing, errors } = useForm<Record<string, string | boolean>>(initial);
    const errorBag = errors as Record<string, string>;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const options = { preserveScroll: true, onSuccess: onClose };

                        if (row) {
                            put(route('logistics.masters.update', [master, row.id]), options);
                        } else {
                            post(route('logistics.masters.store', master), options);
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{row ? 'Ubah data' : 'Tambah data'}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {fields.map((field) => (
                            <div key={field.name} className={cn('grid gap-1.5', field.wide && 'sm:col-span-2')}>
                                {field.type === 'checkbox' ? (
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={data[field.name] === true}
                                            onCheckedChange={(checked) => setData(field.name, checked === true)}
                                        />
                                        {field.label}
                                    </label>
                                ) : (
                                    <>
                                        <Label htmlFor={`f-${field.name}`}>
                                            {field.label}
                                            {field.required ? ' *' : ''}
                                        </Label>
                                        {field.type === 'select' ? (
                                            <NativeSelect
                                                id={`f-${field.name}`}
                                                value={String(data[field.name] ?? '')}
                                                onChange={(e) => setData(field.name, e.target.value)}
                                            >
                                                <option value="">—</option>
                                                {field.options?.map((option) => (
                                                    <option key={option.value} value={option.value}>
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        ) : field.type === 'textarea' ? (
                                            <Textarea
                                                id={`f-${field.name}`}
                                                rows={2}
                                                value={String(data[field.name] ?? '')}
                                                onChange={(e) => setData(field.name, e.target.value)}
                                            />
                                        ) : (
                                            <Input
                                                id={`f-${field.name}`}
                                                type={field.type === 'number' ? 'number' : 'text'}
                                                step={field.type === 'number' ? 'any' : undefined}
                                                min={field.type === 'number' ? 0 : undefined}
                                                value={String(data[field.name] ?? '')}
                                                onChange={(e) => setData(field.name, e.target.value)}
                                                required={field.required}
                                            />
                                        )}
                                    </>
                                )}
                                <InputError message={errorBag[field.name]} />
                            </div>
                        ))}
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
