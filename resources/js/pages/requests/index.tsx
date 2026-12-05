import { RequestStatusBadge, UrgencyBadge } from '@/components/distribution/request-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type RequestOptions, type RequestRow } from '@/types/distribution';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Download, Plus } from 'lucide-react';
import { useState } from 'react';

type Row = RequestRow & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    tab: string;
    counts: Record<string, number>;
    query: TableQuery;
    options: RequestOptions;
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Permintaan Darah', href: '/requests' }];

const tabs = [
    { key: 'new', label: 'Baru' },
    { key: 'process', label: 'Diproses' },
    { key: 'done', label: 'Selesai' },
    { key: 'rejected', label: 'Ditolak/Batal' },
    { key: 'all', label: 'Semua' },
];

const keys = ['hospital_id', 'urgency', 'source', 'from', 'to'] as const;

export default function RequestsIndex({ records, tab, counts, query, options, can }: Props) {
    const [filters, setFilters] = useState<Record<(typeof keys)[number], string>>(
        Object.fromEntries(keys.map((key) => [key, String(query[key] ?? '')])) as Record<(typeof keys)[number], string>,
    );

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'request_number',
            header: 'No. Permintaan',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('requests.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.request_number}
                    </Link>
                    <span className="text-muted-foreground text-xs">{options.sources.find((s) => s.value === row.source)?.label}</span>
                </div>
            ),
        },
        { key: 'hospital', header: 'Rumah Sakit', cell: (row) => <span className="text-sm">{row.hospital ?? '—'}</span> },
        { key: 'summary', header: 'Kebutuhan', cell: (row) => <span className="text-sm">{row.summary}</span> },
        {
            key: 'urgency',
            header: 'Urgensi',
            cell: (row) => <UrgencyBadge urgency={row.urgency} label={row.urgency_label} />,
        },
        {
            key: 'needed_at',
            header: 'Dibutuhkan',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{row.needed_at ? formatDateTime(row.needed_at) : '—'}</span>,
        },
        {
            key: 'created_at',
            header: 'Masuk',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.created_at)}</span>,
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <RequestStatusBadge status={row.status} label={row.status_label} />
                    {row.progress.dispatched > 0 && (
                        <span className="text-muted-foreground text-xs">
                            Terkirim {row.progress.dispatched}/{row.progress.quantity}
                        </span>
                    )}
                </div>
            ),
        },
    ];

    const apply = (search = String(query.search ?? '')) =>
        router.get(route('requests.index'), { ...filters, tab, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('requests.export')}?${new URLSearchParams({ tab, search: String(query.search ?? ''), ...filters }).toString()}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Permintaan Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Permintaan Darah"
                    description="Permintaan dari rumah sakit, portal, dan formulir publik. Permintaan publik wajib diverifikasi sebelum diproses."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('requests.report')}>
                                    <BarChart3 /> Laporan distribusi
                                </Link>
                            </Button>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={route('requests.create')}>
                                        <Plus /> Catat permintaan
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <nav className="flex flex-wrap gap-1 border-b" aria-label="Status permintaan">
                    {tabs.map((item) => (
                        <Link
                            key={item.key}
                            href={route('requests.index', { ...filters, tab: item.key })}
                            preserveState
                            className={cn(
                                '-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
                                tab === item.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                            {counts[item.key] !== undefined && (
                                <span className="bg-muted rounded-full px-1.5 text-xs tabular-nums">{formatNumber(counts[item.key])}</span>
                            )}
                        </Link>
                    ))}
                </nav>

                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="No. permintaan / pemohon…"
                    onSearch={apply}
                    onReset={() => router.get(route('requests.index'), { tab })}
                >
                    <div className="grid gap-1.5 md:w-52">
                        <Label htmlFor="r-hospital">Rumah sakit</Label>
                        <NativeSelect
                            id="r-hospital"
                            value={filters.hospital_id}
                            onChange={(e) => setFilters({ ...filters, hospital_id: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.hospitals.map((hospital) => (
                                <option key={hospital.id} value={hospital.id}>
                                    {hospital.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="r-urgency">Urgensi</Label>
                        <NativeSelect id="r-urgency" value={filters.urgency} onChange={(e) => setFilters({ ...filters, urgency: e.target.value })}>
                            <option value="">Semua</option>
                            {options.urgencies.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-40">
                        <Label htmlFor="r-source">Sumber</Label>
                        <NativeSelect id="r-source" value={filters.source} onChange={(e) => setFilters({ ...filters, source: e.target.value })}>
                            <option value="">Semua</option>
                            {options.sources.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <DateRangeFilter
                        label="Tanggal masuk"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                </FilterBar>

                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada permintaan" />
            </div>
        </AppLayout>
    );
}
