import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter, { type DateRange } from '@/components/shared/date-range-filter';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Plus } from 'lucide-react';
import { useState } from 'react';

interface ActivityRow extends Record<string, unknown> {
    id: number;
    code: string;
    title: string;
    category: string;
    activity_type_label: string;
    is_donor_schedule: boolean;
    starts_at: string;
    ends_at: string;
    location_name: string;
    responsible: string;
    target_period: string | null;
    target_participants: number | null;
    actual_participants: number | null;
    target_bags: number | null;
    actual_bags: number | null;
    media_count: number;
    status: string;
    status_label: string;
}

interface Props {
    activities: Paginated<ActivityRow>;
    filters: TableQuery & {
        status?: string | null;
        category_id?: number | null;
        target_period_id?: number | null;
        from?: string | null;
        to?: string | null;
    };
    options: {
        statuses: Record<string, string>;
        categories: Array<{ id: number; name: string }>;
        periods: Array<{ id: number; name: string }>;
    };
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kegiatan & Dokumentasi', href: '/activities' }];

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    in_review: 'warning',
    published: 'success',
    archived: 'info',
};

export default function ActivityIndex({ activities, filters, options, can }: Props) {
    const [status, setStatus] = useState(filters.status ?? '');
    const [categoryId, setCategoryId] = useState(filters.category_id ? String(filters.category_id) : '');
    const [periodId, setPeriodId] = useState(filters.target_period_id ? String(filters.target_period_id) : '');
    const [range, setRange] = useState<DateRange>({ from: filters.from ?? undefined, to: filters.to ?? undefined });

    const visit = (overrides: Record<string, string | number | undefined>) => {
        router.get(
            route('activities.index'),
            {
                ...filters,
                status: status || undefined,
                category_id: categoryId || undefined,
                target_period_id: periodId || undefined,
                from: range.from || undefined,
                to: range.to || undefined,
                page: 1,
                ...overrides,
            },
            { preserveState: true, replace: true },
        );
    };

    const columns: DataTableColumn<ActivityRow>[] = [
        {
            key: 'code',
            header: 'Kode',
            sortable: true,
            cell: (row) => <span className="font-mono text-xs">{row.code}</span>,
        },
        {
            key: 'title',
            header: 'Kegiatan',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('activities.show', row.id)} className="text-primary font-medium hover:underline">
                        {row.title}
                    </Link>
                    <span className="text-muted-foreground text-xs">
                        {row.category} · {row.activity_type_label}
                        {row.is_donor_schedule ? ' · Jadwal Donor Publik' : ''}
                    </span>
                </div>
            ),
        },
        {
            key: 'starts_at',
            header: 'Jadwal & Lokasi',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>{formatDateTime(row.starts_at)}</span>
                    <span className="text-muted-foreground">{row.location_name}</span>
                </div>
            ),
        },
        {
            key: 'responsible',
            header: 'Penanggung Jawab',
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>{row.responsible}</span>
                    {row.target_period && <span className="text-muted-foreground">{row.target_period}</span>}
                </div>
            ),
        },
        {
            key: 'actual_bags',
            header: 'Realisasi',
            className: 'text-right text-xs tabular-nums',
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span>
                        {formatNumber(row.actual_participants ?? 0)} / {formatNumber(row.target_participants ?? 0)} peserta
                    </span>
                    <span className="text-muted-foreground">
                        {formatNumber(row.actual_bags ?? 0)} / {formatNumber(row.target_bags ?? 0)} kantong · {formatNumber(row.media_count)} foto
                    </span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            sortable: true,
            cell: (row) => <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kegiatan & Dokumentasi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Kegiatan & Dokumentasi"
                    description="Kelola rencana, penanggung jawab, realisasi, galeri foto berpersetujuan, dan publikasi ke landing page."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('activities.report')}>
                                    <BarChart3 /> Laporan Realisasi
                                </Link>
                            </Button>
                            {can.export && (
                                <ExportButton
                                    href={route('activities.export')}
                                    query={{
                                        search: filters.search,
                                        status: filters.status ?? undefined,
                                        category_id: filters.category_id ?? undefined,
                                        target_period_id: filters.target_period_id ?? undefined,
                                        from: filters.from ?? undefined,
                                        to: filters.to ?? undefined,
                                    }}
                                    formats={['xlsx', 'pdf', 'csv']}
                                />
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={route('activities.create')}>
                                        <Plus /> Tambah Kegiatan
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <FilterBar
                    search={filters.search ?? ''}
                    searchPlaceholder="Cari kode, judul, atau lokasi…"
                    onSearch={(search) => visit({ search: search || undefined })}
                    onReset={() => {
                        setStatus('');
                        setCategoryId('');
                        setPeriodId('');
                        setRange({ from: undefined, to: undefined });
                        router.get(route('activities.index'));
                    }}
                >
                    <NativeSelect aria-label="Status kegiatan" value={status} onChange={(e) => setStatus(e.target.value)} className="md:w-44">
                        <option value="">Semua status</option>
                        {Object.entries(options.statuses).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Kategori kegiatan"
                        value={categoryId}
                        onChange={(e) => setCategoryId(e.target.value)}
                        className="md:w-44"
                    >
                        <option value="">Semua kategori</option>
                        {options.categories.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect aria-label="Periode target" value={periodId} onChange={(e) => setPeriodId(e.target.value)} className="md:w-44">
                        <option value="">Semua periode</option>
                        {options.periods.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <DateRangeFilter label="Tanggal kegiatan" value={range} onChange={setRange} />
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={activities}
                    query={filters}
                    emptyTitle="Belum ada data kegiatan"
                    emptyDescription="Tambahkan kegiatan donor darah, edukasi, sosialisasi, atau kerja sama UDD."
                />
            </div>
        </AppLayout>
    );
}
