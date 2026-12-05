import { type Option, qty } from '@/components/logistics/logistics-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

type ItemRow = {
    id: number;
    code: string;
    name: string;
    category: string | null;
    unit: string | null;
    stock: number;
    min_stock: number;
    max_stock: number | null;
    status: 'out' | 'low' | 'over' | 'ok';
    status_label: string;
    tracked: boolean;
} & Record<string, unknown>;

type LotRow = {
    id: number;
    item_id: number;
    item_code: string;
    item_name: string;
    unit: string | null;
    warehouse: string;
    batch_no: string;
    serial_no: string;
    expiry_date: string | null;
    quantity: number;
    days_left: number | null;
} & Record<string, unknown>;

interface Props {
    records: Paginated<ItemRow> | Paginated<LotRow>;
    view: 'items' | 'lots';
    query: TableQuery;
    options: { warehouses: Option[]; categories: Option[] };
    expiryDays: number;
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Logistik', href: '/logistics' },
    { title: 'Saldo stok', href: '/logistics/stock' },
];

const tones = { out: 'danger', low: 'warning', over: 'info', ok: 'success' } as const;

export default function StockIndex({ records, view, query, options, expiryDays, can }: Props) {
    const [filters, setFilters] = useState({
        warehouse_id: String(query.warehouse_id ?? ''),
        category_id: String(query.category_id ?? ''),
        status: String(query.status ?? ''),
        expiry: String(query.expiry ?? ''),
    });
    const apply = (search = String(query.search ?? '')) =>
        router.get(route('logistics.stock.index'), { ...filters, view, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('logistics.stock.export')}?${new URLSearchParams({ view, search: String(query.search ?? ''), ...filters }).toString()}`;

    const itemColumns: DataTableColumn<ItemRow>[] = [
        {
            key: 'name',
            header: 'Barang',
            sortable: true,
            cell: (row) => (
                <div className="grid">
                    <Link
                        href={route('logistics.card', { item_id: row.id, warehouse_id: filters.warehouse_id || undefined })}
                        className="font-medium hover:underline"
                    >
                        {row.name}
                    </Link>
                    <span className="text-muted-foreground font-mono text-xs">{row.code}</span>
                </div>
            ),
        },
        { key: 'category', header: 'Kategori', cell: (row) => <span className="text-sm">{row.category ?? '—'}</span> },
        {
            key: 'stock_quantity',
            header: 'Saldo',
            sortable: true,
            cell: (row) => (
                <span className="font-mono text-sm">
                    {qty(row.stock)} {row.unit}
                </span>
            ),
        },
        {
            key: 'min',
            header: 'Min / maks',
            cell: (row) => (
                <span className="text-muted-foreground font-mono text-xs">
                    {qty(row.min_stock)} / {row.max_stock === null ? '—' : qty(row.max_stock)}
                </span>
            ),
        },
        { key: 'status', header: 'Status', cell: (row) => <StatusBadge label={row.status_label} tone={tones[row.status]} /> },
    ];

    const lotColumns: DataTableColumn<LotRow>[] = [
        {
            key: 'item',
            header: 'Barang',
            cell: (row) => (
                <div className="grid">
                    <Link href={route('logistics.card', { item_id: row.item_id })} className="font-medium hover:underline">
                        {row.item_name}
                    </Link>
                    <span className="text-muted-foreground font-mono text-xs">{row.item_code}</span>
                </div>
            ),
        },
        { key: 'warehouse', header: 'Gudang', cell: (row) => <span className="text-sm">{row.warehouse}</span> },
        {
            key: 'batch',
            header: 'Batch / SN',
            cell: (row) => (
                <span className="font-mono text-xs">{[row.batch_no, row.serial_no && `SN ${row.serial_no}`].filter(Boolean).join(' · ') || '—'}</span>
            ),
        },
        {
            key: 'expiry_date',
            header: 'Kedaluwarsa',
            sortable: true,
            cell: (row) =>
                row.expiry_date ? (
                    <span
                        className={cn(
                            'text-sm',
                            row.days_left !== null && row.days_left < 0
                                ? 'font-semibold text-red-700'
                                : row.days_left !== null && row.days_left <= expiryDays && 'text-amber-700',
                        )}
                    >
                        {formatDate(row.expiry_date)}
                        <span className="block text-xs">
                            {row.days_left !== null && (row.days_left < 0 ? `lewat ${-row.days_left} hari` : `${row.days_left} hari lagi`)}
                        </span>
                    </span>
                ) : (
                    <span className="text-muted-foreground text-sm">—</span>
                ),
        },
        {
            key: 'quantity',
            header: 'Saldo',
            sortable: true,
            cell: (row) => (
                <span className="font-mono text-sm">
                    {qty(row.quantity)} {row.unit}
                </span>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Saldo stok" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Saldo stok logistik"
                    description="Saldo berasal dari kartu stok (penerimaan, pengeluaran, transfer, retur, opname). Tidak ada kolom jumlah yang dapat diedit manual."
                    actions={
                        can.export && (
                            <Button variant="outline" asChild>
                                <a href={exportUrl}>
                                    <Download /> Ekspor CSV
                                </a>
                            </Button>
                        )
                    }
                />
                <nav className="flex gap-1 border-b">
                    {[
                        { key: 'items', label: 'Per barang' },
                        { key: 'lots', label: 'Per batch & kedaluwarsa' },
                    ].map((tab) => (
                        <Link
                            key={tab.key}
                            href={route('logistics.stock.index', { view: tab.key, warehouse_id: filters.warehouse_id || undefined })}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                view === tab.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </nav>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder={view === 'items' ? 'Kode, nama, merek…' : 'Barang, batch, nomor seri…'}
                    onSearch={apply}
                    onReset={() => router.get(route('logistics.stock.index'), { view })}
                >
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="s-wh">Gudang</Label>
                        <NativeSelect
                            id="s-wh"
                            value={filters.warehouse_id}
                            onChange={(e) => setFilters({ ...filters, warehouse_id: e.target.value })}
                        >
                            <option value="">Semua gudang</option>
                            {options.warehouses.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="s-cat">Kategori</Label>
                        <NativeSelect
                            id="s-cat"
                            value={filters.category_id}
                            onChange={(e) => setFilters({ ...filters, category_id: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.categories.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {view === 'items' ? (
                        <div className="grid gap-1.5 md:w-44">
                            <Label htmlFor="s-status">Status</Label>
                            <NativeSelect id="s-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                                <option value="">Semua</option>
                                <option value="low">Di bawah minimum</option>
                                <option value="out">Habis</option>
                                <option value="over">Melebihi maksimum</option>
                            </NativeSelect>
                        </div>
                    ) : (
                        <div className="grid gap-1.5 md:w-48">
                            <Label htmlFor="s-exp">Kedaluwarsa</Label>
                            <NativeSelect id="s-exp" value={filters.expiry} onChange={(e) => setFilters({ ...filters, expiry: e.target.value })}>
                                <option value="">Semua batch</option>
                                <option value="expiring">≤ {expiryDays} hari lagi</option>
                                <option value="expired">Sudah kedaluwarsa</option>
                            </NativeSelect>
                        </div>
                    )}
                </FilterBar>
                {view === 'items' ? (
                    <DataTable columns={itemColumns} data={records as Paginated<ItemRow>} query={query} emptyTitle="Tidak ada barang" />
                ) : (
                    <DataTable columns={lotColumns} data={records as Paginated<LotRow>} query={query} emptyTitle="Tidak ada batch" />
                )}
            </div>
        </AppLayout>
    );
}
