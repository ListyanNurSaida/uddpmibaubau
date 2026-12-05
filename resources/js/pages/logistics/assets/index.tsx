import AssetFormDialog, { type AssetOptions, type AssetRow, assetStatusTone } from '@/components/logistics/asset-form';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    records: Paginated<AssetRow>;
    query: TableQuery;
    options: AssetOptions;
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Logistik', href: '/logistics' },
    { title: 'Register aset', href: '/logistics/assets' },
];

export default function AssetIndex({ records, query, options, can }: Props) {
    const [creating, setCreating] = useState(false);
    const [filters, setFilters] = useState({
        status: String(query.status ?? ''),
        category_id: String(query.category_id ?? ''),
        due: String(query.due ?? ''),
    });
    const exportUrl = `${route('logistics.assets.export')}?${new URLSearchParams({ search: String(query.search ?? ''), ...filters }).toString()}`;

    const columns: DataTableColumn<AssetRow>[] = [
        {
            key: 'code',
            header: 'Aset',
            sortable: true,
            cell: (row) => (
                <div className="grid">
                    <Link href={route('logistics.assets.show', row.id)} className="font-medium hover:underline">
                        {row.name}
                    </Link>
                    <span className="text-muted-foreground font-mono text-xs">
                        {row.code}
                        {row.serial_no && ` · SN ${row.serial_no}`}
                    </span>
                </div>
            ),
        },
        {
            key: 'location',
            header: 'Lokasi / PJ',
            cell: (row) => <span className="text-sm">{[row.location, row.responsible].filter(Boolean).join(' · ') || '—'}</span>,
        },
        {
            key: 'next_maintenance_at',
            header: 'Pemeliharaan',
            sortable: true,
            cell: (row) => (
                <span className={row.maintenance_due ? 'text-sm font-semibold text-amber-700' : 'text-sm'}>
                    {row.next_maintenance_at ? formatDate(row.next_maintenance_at) : '—'}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <StatusBadge label={row.status_label} tone={assetStatusTone(row.status)} />
                    <span className="text-muted-foreground text-xs">{row.condition_label}</span>
                    {row.status === 'loaned' && (
                        <span className={row.loan_overdue ? 'text-xs font-semibold text-red-700' : 'text-muted-foreground text-xs'}>
                            {row.borrower} · kembali {formatDate(row.loan_due_at)}
                        </span>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Register aset" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Register aset"
                    description="Inventaris tetap: lokasi, penanggung jawab, pemeliharaan, kalibrasi, peminjaman, dan riwayat servis."
                    actions={
                        <>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                            {can.create && (
                                <Button onClick={() => setCreating(true)}>
                                    <Plus /> Daftarkan aset
                                </Button>
                            )}
                        </>
                    }
                />
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Kode, nama, nomor seri…"
                    onSearch={(search) =>
                        router.get(route('logistics.assets.index'), { ...filters, search, page: 1 }, { preserveState: true, replace: true })
                    }
                    onReset={() => router.get(route('logistics.assets.index'))}
                >
                    <div className="grid gap-1.5 md:w-40">
                        <Label htmlFor="as-status">Status</Label>
                        <NativeSelect id="as-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                            <option value="">Belum dihapuskan</option>
                            {Object.entries(options.statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="as-cat">Kategori</Label>
                        <NativeSelect
                            id="as-cat"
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
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="as-due">Perlu perhatian</Label>
                        <NativeSelect id="as-due" value={filters.due} onChange={(e) => setFilters({ ...filters, due: e.target.value })}>
                            <option value="">—</option>
                            <option value="maintenance">Jatuh tempo pemeliharaan</option>
                            <option value="loan">Pinjaman terlambat</option>
                        </NativeSelect>
                    </div>
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada aset" />
            </div>
            {creating && <AssetFormDialog options={options} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}
