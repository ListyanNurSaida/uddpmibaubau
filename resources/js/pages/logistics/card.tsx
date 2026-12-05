import { type Option, qty } from '@/components/logistics/logistics-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import EmptyState from '@/components/shared/empty-state';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Search } from 'lucide-react';
import { useState } from 'react';

type Row = {
    id: number;
    occurred_at: string;
    document_id: number;
    document_number: string;
    type_label: string;
    warehouse: string;
    lot: string;
    in: number | null;
    out: number | null;
    balance: number;
    user: string | null;
    note: string | null;
    is_reversal: boolean;
} & Record<string, unknown>;

interface Props {
    item: { id: number; code: string; name: string; unit: string | null; category: string | null; min_stock: number } | null;
    movements: Paginated<Row> | null;
    opening: number;
    closing: number;
    items: Array<Option & { code: string }>;
    warehouses: Option[];
    query: TableQuery;
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Logistik', href: '/logistics' },
    { title: 'Kartu stok', href: '/logistics/card' },
];

export default function StockCard({ item, movements, opening, closing, items, warehouses, query, can }: Props) {
    const [filters, setFilters] = useState({
        item_id: String(query.item_id ?? ''),
        warehouse_id: String(query.warehouse_id ?? ''),
        from: String(query.from ?? ''),
        to: String(query.to ?? ''),
    });
    const apply = () => router.get(route('logistics.card'), filters, { preserveState: true, replace: true });
    const exportUrl = `${route('logistics.card.export')}?${new URLSearchParams(filters).toString()}`;

    const columns: DataTableColumn<Row>[] = [
        { key: 'occurred_at', header: 'Waktu', cell: (row) => <span className="text-xs">{formatDateTime(row.occurred_at)}</span> },
        {
            key: 'document',
            header: 'Dokumen',
            cell: (row) => (
                <div className="grid">
                    <Link href={route('logistics.documents.show', row.document_id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.document_number}
                    </Link>
                    <span className={cn('text-xs', row.is_reversal ? 'text-red-700' : 'text-muted-foreground')}>{row.type_label}</span>
                </div>
            ),
        },
        { key: 'warehouse', header: 'Gudang', cell: (row) => <span className="text-sm">{row.warehouse}</span> },
        { key: 'lot', header: 'Batch', cell: (row) => <span className="text-xs">{row.lot}</span> },
        {
            key: 'in',
            header: 'Masuk',
            cell: (row) => <span className="font-mono text-sm text-emerald-700 dark:text-emerald-400">{row.in === null ? '' : qty(row.in)}</span>,
        },
        {
            key: 'out',
            header: 'Keluar',
            cell: (row) => <span className="font-mono text-sm text-red-700 dark:text-red-400">{row.out === null ? '' : qty(row.out)}</span>,
        },
        { key: 'balance', header: 'Saldo', cell: (row) => <span className="font-mono text-sm font-semibold">{qty(row.balance)}</span> },
        { key: 'user', header: 'Petugas', cell: (row) => <span className="text-muted-foreground text-xs">{row.user ?? '—'}</span> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={item ? `Kartu stok ${item.name}` : 'Kartu stok'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={item ? `Kartu stok: ${item.name}` : 'Kartu stok'}
                    description={
                        item
                            ? `${item.code} · ${item.category ?? 'Tanpa kategori'} · satuan ${item.unit ?? '—'}`
                            : 'Pilih barang untuk melihat mutasi dan saldo berjalan.'
                    }
                    actions={
                        item &&
                        can.export && (
                            <Button variant="outline" asChild>
                                <a href={exportUrl}>
                                    <Download /> Ekspor CSV
                                </a>
                            </Button>
                        )
                    }
                />
                <form
                    className="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end"
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply();
                    }}
                >
                    <div className="grid gap-1.5 md:w-80">
                        <Label htmlFor="c-item">Barang</Label>
                        <NativeSelect id="c-item" value={filters.item_id} onChange={(e) => setFilters({ ...filters, item_id: e.target.value })}>
                            <option value="">Pilih barang…</option>
                            {items.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.code} — {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="c-wh">Gudang</Label>
                        <NativeSelect
                            id="c-wh"
                            value={filters.warehouse_id}
                            onChange={(e) => setFilters({ ...filters, warehouse_id: e.target.value })}
                        >
                            <option value="">Semua gudang</option>
                            {warehouses.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <DateRangeFilter
                        label="Periode"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                    <Button type="submit">
                        <Search /> Tampilkan
                    </Button>
                </form>

                {item && movements ? (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Summary label="Saldo awal periode" value={`${qty(opening)} ${item.unit ?? ''}`} />
                            <Summary label="Saldo akhir periode" value={`${qty(closing)} ${item.unit ?? ''}`} />
                            <Summary
                                label="Stok minimum"
                                value={`${qty(item.min_stock)} ${item.unit ?? ''}`}
                                warn={item.min_stock > 0 && closing < item.min_stock}
                            />
                        </div>
                        <DataTable columns={columns} data={movements} query={query} emptyTitle="Tidak ada mutasi pada periode ini" />
                    </>
                ) : (
                    <EmptyState title="Belum ada barang dipilih" description="Pilih barang lalu tekan Tampilkan." />
                )}
            </div>
        </AppLayout>
    );
}

function Summary({ label, value, warn }: { label: string; value: string; warn?: boolean }) {
    return (
        <div className={cn('grid gap-1 rounded-xl border p-4', warn && 'border-amber-400')}>
            <span className="text-muted-foreground text-xs">{label}</span>
            <span className="font-mono text-lg font-semibold">{value}</span>
        </div>
    );
}
