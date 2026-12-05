import ScanInput from '@/components/donor/scan-input';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { ComponentStatusBadge, ExpiryText } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

export interface StockOptions {
    types: Array<{ id: number; code: string; name: string; attributes: Record<string, unknown> | null }>;
    locations: Array<{ id: number; code: string; name: string; attributes: Record<string, unknown> | null }>;
    statuses: Array<{ value: string; label: string }>;
    abo: string[];
    rh: Array<{ value: string; label: string }>;
}

interface Row extends Record<string, unknown> {
    id: number;
    component_number: string;
    type: string | null;
    type_code: string | null;
    blood_group: string | null;
    status: string;
    expired: boolean;
    produced_at: string;
    expires_at: string;
    location: string | null;
}

interface Props {
    records: Paginated<Row>;
    query: TableQuery;
    options: StockOptions;
    nearExpiryDays: number;
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok Darah', href: '/stock' },
    { title: 'Daftar Kantong', href: '/stock/components' },
];

const keys = ['status', 'component_type_id', 'abo', 'rh', 'storage_location_id', 'expiring'] as const;

export default function Components({ records, query, options, nearExpiryDays, can }: Props) {
    const [filters, setFilters] = useState<Record<(typeof keys)[number], string>>({
        ...(Object.fromEntries(keys.map((key) => [key, String(query[key] ?? '')])) as Record<(typeof keys)[number], string>),
        status: String(query.status ?? 'in_stock'),
    });

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'component_number',
            header: 'No. Produk',
            sortable: true,
            cell: (row) => (
                <Link href={route('stock.components.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                    {row.component_number}
                </Link>
            ),
        },
        {
            key: 'type',
            header: 'Komponen',
            cell: (row) => (
                <span className="text-sm">
                    <strong>{row.type_code}</strong> <span className="text-muted-foreground">{row.type}</span>
                </span>
            ),
        },
        {
            key: 'blood_group',
            header: 'Gol.',
            cell: (row) =>
                row.blood_group ? (
                    <span className="font-semibold">{row.blood_group}</span>
                ) : (
                    <span className="text-muted-foreground text-xs">Belum dikonfirmasi</span>
                ),
        },
        {
            key: 'produced_at',
            header: 'Diproduksi',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.produced_at)}</span>,
        },
        {
            key: 'expires_at',
            header: 'Kedaluwarsa',
            sortable: true,
            cell: (row) => (
                <span className="text-sm whitespace-nowrap">
                    <ExpiryText iso={row.expires_at} nearDays={nearExpiryDays} />
                </span>
            ),
        },
        { key: 'location', header: 'Lokasi', cell: (row) => <span className="text-sm">{row.location ?? '—'}</span> },
        { key: 'status', header: 'Status', cell: (row) => <ComponentStatusBadge status={row.status} expired={row.expired} /> },
    ];

    const apply = (search = String(query.search ?? '')) =>
        router.get(
            route('stock.components.index'),
            { ...query, ...filters, expiring: filters.expiring === '1' ? 1 : '', search, page: 1 },
            { preserveState: true, replace: true },
        );
    const exportUrl = `${route('stock.components.export')}?${new URLSearchParams({ search: String(query.search ?? ''), ...filters }).toString()}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daftar Kantong" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Daftar Kantong Produk"
                    description="Urutan bawaan: kedaluwarsa terdekat lebih dahulu."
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
                <div className="grid gap-1.5 md:max-w-md">
                    <Label htmlFor="scan-component">Pindai label produk</Label>
                    <ScanInput
                        id="scan-component"
                        placeholder="Nomor produk…"
                        onScan={(code) => router.get(route('stock.components.lookup'), { code })}
                    />
                </div>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Nomor produk/kantong…"
                    onSearch={apply}
                    onReset={() => router.get(route('stock.components.index'))}
                >
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="c-status">Status</Label>
                        <NativeSelect id="c-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                            <option value="in_stock">Semua di UDD</option>
                            <option value="available">Tersedia (siap keluar)</option>
                            {options.statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                            <option value="all">Semua status</option>
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-40">
                        <Label htmlFor="c-type">Komponen</Label>
                        <NativeSelect
                            id="c-type"
                            value={filters.component_type_id}
                            onChange={(e) => setFilters({ ...filters, component_type_id: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.types.map((type) => (
                                <option key={type.id} value={type.id}>
                                    {type.code} — {type.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-28">
                        <Label htmlFor="c-abo">ABO</Label>
                        <NativeSelect id="c-abo" value={filters.abo} onChange={(e) => setFilters({ ...filters, abo: e.target.value })}>
                            <option value="">Semua</option>
                            {options.abo.map((abo) => (
                                <option key={abo} value={abo}>
                                    {abo}
                                </option>
                            ))}
                            <option value="unknown">Belum dikonfirmasi</option>
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-24">
                        <Label htmlFor="c-rh">Rh</Label>
                        <NativeSelect id="c-rh" value={filters.rh} onChange={(e) => setFilters({ ...filters, rh: e.target.value })}>
                            <option value="">Semua</option>
                            {options.rh.map((rh) => (
                                <option key={rh.value} value={rh.value}>
                                    {rh.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="c-loc">Lokasi</Label>
                        <NativeSelect
                            id="c-loc"
                            value={filters.storage_location_id}
                            onChange={(e) => setFilters({ ...filters, storage_location_id: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.locations.map((location) => (
                                <option key={location.id} value={location.id}>
                                    {location.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <label className="flex items-center gap-2 pb-2 text-sm">
                        <Checkbox
                            checked={filters.expiring === '1'}
                            onCheckedChange={(checked) => setFilters({ ...filters, expiring: checked === true ? '1' : '' })}
                        />
                        Mendekati kedaluwarsa
                    </label>
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada kantong" />
            </div>
        </AppLayout>
    );
}
