import { type Option } from '@/components/logistics/logistics-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

type Row = Record<string, string | number | null>;

interface Props {
    tab: string;
    tabs: Array<{ key: string; label: string }>;
    columns: Array<{ key: string; label: string; align?: 'right' }>;
    records: Paginated<Row>;
    totals: Record<string, number>;
    query: TableQuery;
    options: { warehouses: Option[]; vendors: Option[]; work_units: Option[] };
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Logistik', href: '/logistics' },
    { title: 'Laporan', href: '/logistics/reports' },
];

export default function LogisticReports({ tab, tabs, columns, records, totals, query, options, can }: Props) {
    const [filters, setFilters] = useState({
        from: String(query.from ?? ''),
        to: String(query.to ?? ''),
        warehouse_id: String(query.warehouse_id ?? ''),
        vendor_id: String(query.vendor_id ?? ''),
        work_unit_id: String(query.work_unit_id ?? ''),
    });
    const apply = (search = String(query.search ?? '')) =>
        router.get(route('logistics.reports.index'), { ...filters, tab, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('logistics.reports.export')}?${new URLSearchParams({ tab, search: String(query.search ?? ''), ...filters }).toString()}`;

    const tableColumns: DataTableColumn<Row>[] = columns.map((column) => ({
        key: column.key,
        header: column.label,
        cell: (row) => {
            const value = row[column.key];

            if (column.key === 'number' && row.document_id) {
                return (
                    <Link
                        href={route('logistics.documents.show', Number(row.document_id))}
                        className="font-mono text-xs font-semibold hover:underline"
                    >
                        {value}
                    </Link>
                );
            }

            return (
                <span className={cn('text-sm', column.align === 'right' && 'block text-right font-mono')}>
                    {typeof value === 'number' ? formatNumber(value, column.key.includes('value') || column.key === 'price' ? 2 : 3) : (value ?? '')}
                </span>
            );
        },
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan logistik" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laporan logistik"
                    description="Nilai rupiah berasal dari harga di dokumen pembelian, bukan penilaian persediaan. Saldo dan batch ada di halaman Saldo Stok."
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
                <nav className="flex flex-wrap gap-1 border-b">
                    {tabs.map((item) => (
                        <Link
                            key={item.key}
                            href={route('logistics.reports.index', { tab: item.key, from: filters.from, to: filters.to })}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                tab === item.key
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
                    searchPlaceholder="Barang atau nomor…"
                    onSearch={apply}
                    onReset={() => router.get(route('logistics.reports.index'), { tab })}
                >
                    <DateRangeFilter
                        label="Periode"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                    {tab !== 'vendors' && (
                        <div className="grid gap-1.5 md:w-44">
                            <Label htmlFor="r-wh">Gudang</Label>
                            <NativeSelect
                                id="r-wh"
                                value={filters.warehouse_id}
                                onChange={(e) => setFilters({ ...filters, warehouse_id: e.target.value })}
                            >
                                <option value="">Semua</option>
                                {options.warehouses.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    {(tab === 'receipts' || tab === 'vendors') && (
                        <div className="grid gap-1.5 md:w-48">
                            <Label htmlFor="r-vendor">Vendor</Label>
                            <NativeSelect
                                id="r-vendor"
                                value={filters.vendor_id}
                                onChange={(e) => setFilters({ ...filters, vendor_id: e.target.value })}
                            >
                                <option value="">Semua</option>
                                {options.vendors.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    {tab === 'issues' && (
                        <div className="grid gap-1.5 md:w-44">
                            <Label htmlFor="r-unit">Unit</Label>
                            <NativeSelect
                                id="r-unit"
                                value={filters.work_unit_id}
                                onChange={(e) => setFilters({ ...filters, work_unit_id: e.target.value })}
                            >
                                <option value="">Semua</option>
                                {options.work_units.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                </FilterBar>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {Object.entries(totals).map(([label, value]) => (
                        <div key={label} className="grid gap-1 rounded-xl border p-4">
                            <span className="text-muted-foreground text-xs">{label}</span>
                            <span className="font-mono text-lg font-semibold">{formatNumber(value, label.includes('Rp') ? 2 : 3)}</span>
                        </div>
                    ))}
                </div>
                <DataTable columns={tableColumns} data={records} query={query} emptyTitle="Tidak ada data pada periode ini" />
            </div>
        </AppLayout>
    );
}
