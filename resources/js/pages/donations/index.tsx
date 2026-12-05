import ScanInput from '@/components/donor/scan-input';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { type DonorOptions, type ValueLabel } from '../donors/index';

interface Row extends Record<string, unknown> {
    id: number;
    donation_number: string;
    bag_number: string;
    status: string;
    volume_ml: number | null;
    category_label: string;
    started_at: string;
    donor: { id: number; donor_number: string; name: string; blood_group_label: string | null };
    bag_type: string | null;
    collector: string | null;
}

interface Props {
    records: Paginated<Row>;
    query: TableQuery;
    options: DonorOptions & { statuses: ValueLabel[] };
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengambilan Darah', href: '/donations' }];
const statusTone: Record<string, 'success' | 'warning' | 'neutral'> = { completed: 'success', incomplete: 'warning', voided: 'neutral' };
const keys = ['from', 'to', 'category', 'status', 'location_type'] as const;

export default function DonationIndex({ records, query, options, can }: Props) {
    const [filters, setFilters] = useState<Record<(typeof keys)[number], string>>(
        Object.fromEntries(keys.map((key) => [key, String(query[key] ?? '')])) as Record<(typeof keys)[number], string>,
    );
    const statusLabel = (value: string) => options.statuses.find((item) => item.value === value)?.label ?? value;

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'started_at',
            header: 'Waktu',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.started_at)}</span>,
        },
        {
            key: 'bag_number',
            header: 'Kantong / Donasi',
            sortable: true,
            cell: (row) => (
                <Link href={route('donations.show', row.id)} className="grid font-mono text-xs hover:underline">
                    <span className="font-semibold">{row.bag_number}</span>
                    <span className="text-muted-foreground">{row.donation_number}</span>
                </Link>
            ),
        },
        {
            key: 'donor',
            header: 'Pendonor',
            cell: (row) => (
                <Link href={route('donors.show', row.donor.id)} className="grid hover:underline">
                    <span className="text-sm font-medium">{row.donor.name}</span>
                    <span className="text-muted-foreground text-xs">
                        {row.donor.donor_number} · Gol. {row.donor.blood_group_label ?? '?'}
                    </span>
                </Link>
            ),
        },
        { key: 'category_label', header: 'Kategori', cell: (row) => <span className="text-sm">{row.category_label}</span> },
        {
            key: 'volume_ml',
            header: 'Kantong & Volume',
            sortable: true,
            cell: (row) => (
                <span className="text-sm">
                    {row.bag_type ?? '—'}
                    {row.volume_ml ? ` · ${row.volume_ml} ml` : ''}
                </span>
            ),
        },
        { key: 'collector', header: 'Petugas', cell: (row) => <span className="text-sm">{row.collector ?? '—'}</span> },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => <StatusBadge label={statusLabel(row.status)} tone={statusTone[row.status] ?? 'neutral'} />,
        },
    ];

    const apply = (search = String(query.search ?? '')) =>
        router.get(route('donations.index'), { ...query, ...filters, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('donations.export')}?${new URLSearchParams({ search: String(query.search ?? ''), ...filters }).toString()}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengambilan Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengambilan Darah"
                    description="Daftar donasi dan kantong. Pengambilan baru dicatat dari skrining pendonor yang layak."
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
                    <Label htmlFor="scan-bag">Pindai kantong / donasi</Label>
                    <ScanInput
                        id="scan-bag"
                        placeholder="Nomor kantong atau donasi…"
                        onScan={(code) => router.get(route('donations.lookup'), { code })}
                    />
                </div>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="No. kantong/donasi, nama pendonor…"
                    onSearch={apply}
                    onReset={() => router.get(route('donations.index'))}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="d-from">Dari</Label>
                        <Input id="d-from" type="date" value={filters.from} onChange={(e) => setFilters({ ...filters, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="d-to">Sampai</Label>
                        <Input id="d-to" type="date" value={filters.to} onChange={(e) => setFilters({ ...filters, to: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5 md:w-40">
                        <Label htmlFor="d-cat">Kategori</Label>
                        <NativeSelect id="d-cat" value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })}>
                            <option value="">Semua</option>
                            {options.categories.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="d-status">Status</Label>
                        <NativeSelect id="d-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                            <option value="">Semua</option>
                            {options.statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="d-loc">Lokasi</Label>
                        <NativeSelect
                            id="d-loc"
                            value={filters.location_type}
                            onChange={(e) => setFilters({ ...filters, location_type: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.location_types.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada pengambilan darah" />
            </div>
        </AppLayout>
    );
}
