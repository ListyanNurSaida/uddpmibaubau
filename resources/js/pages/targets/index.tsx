import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarRange, Plus, Printer, TrendingUp } from 'lucide-react';
import { useState } from 'react';

interface TargetRow extends Record<string, unknown> {
    id: number;
    target_period_id: number;
    period_name: string;
    period_type: string;
    metric_key: string;
    metric_label: string;
    group: string;
    group_label: string;
    formula: string;
    title: string;
    scope_label: string;
    unit: string;
    comparison_mode: string;
    target_value: number;
    actual_value: number;
    variance: number;
    achievement_pct: number;
    achieved: boolean;
    progress_status: 'achieved' | 'on_track' | 'behind';
    version: number;
    status: string;
    status_label: string;
}

interface TrendPoint {
    period_id: number;
    code: string;
    name: string;
    target_total: number;
    actual_total: number;
    achievement_rate: number;
}

interface Props {
    targets: Paginated<TargetRow>;
    periods: Array<{ id: number; code: string; name: string; period_type: string; starts_on: string; ends_on: string }>;
    summary: { total: number; approved: number; achieved: number; avg_achievement_pct: number };
    trends: { weekly: TrendPoint[]; monthly: TrendPoint[] };
    metricDefinitions: Array<{ key: string; label: string; group_label: string; unit: string; formula: string }>;
    filters: TableQuery & { period_id?: number | null; period_type?: string | null; group?: string | null; status?: string | null };
    options: { period_types: Record<string, string>; statuses: Record<string, string>; groups: Record<string, string> };
    can: { create: boolean; export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Target & Pencapaian', href: '/targets' }];

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    pending_approval: 'warning',
    approved: 'success',
    rejected: 'danger',
};

const progressTone: Record<string, StatusTone> = {
    achieved: 'success',
    on_track: 'info',
    behind: 'warning',
};

const progressLabel: Record<string, string> = {
    achieved: 'Tercapai',
    on_track: 'Mendekati',
    behind: 'Perlu dorongan',
};

function TrendCard({ title, points }: { title: string; points: TrendPoint[] }) {
    return (
        <section className="grid gap-3 rounded-xl border p-4">
            <div className="flex items-center gap-2">
                <TrendingUp className="text-primary size-4" />
                <h2 className="text-sm font-semibold">{title}</h2>
            </div>
            {points.length === 0 ? (
                <p className="text-muted-foreground text-sm">Belum ada target disetujui pada periode ini.</p>
            ) : (
                <div className="grid gap-2.5">
                    {points.map((point) => (
                        <div key={point.period_id} className="grid gap-1">
                            <div className="flex items-center justify-between gap-2 text-xs">
                                <span className="truncate font-medium">{point.name}</span>
                                <span className="text-muted-foreground shrink-0 tabular-nums">{formatNumber(point.achievement_rate, 1)}%</span>
                            </div>
                            <div className="bg-muted h-2 overflow-hidden rounded-full">
                                <div
                                    className="bg-primary h-full rounded-full transition-all"
                                    style={{ width: `${Math.min(100, point.achievement_rate)}%` }}
                                />
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

export default function TargetIndex({ targets, periods, summary, trends, metricDefinitions, filters, options, can }: Props) {
    const [periodId, setPeriodId] = useState(filters.period_id ? String(filters.period_id) : '');
    const [periodType, setPeriodType] = useState(filters.period_type ?? '');
    const [group, setGroup] = useState(filters.group ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [showFormulas, setShowFormulas] = useState(false);

    const visit = (overrides: Record<string, string | number | undefined>) => {
        router.get(
            route('targets.index'),
            {
                ...filters,
                period_id: periodId || undefined,
                period_type: periodType || undefined,
                group: group || undefined,
                status: status || undefined,
                page: 1,
                ...overrides,
            },
            { preserveState: true, replace: true },
        );
    };

    const columns: DataTableColumn<TargetRow>[] = [
        {
            key: 'title',
            header: 'Indikator & Target',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('targets.show', row.id)} className="text-primary font-medium hover:underline">
                        {row.title}
                    </Link>
                    <span className="text-muted-foreground text-xs">
                        {row.group_label} · {row.period_name}
                        {row.scope_label ? ` · ${row.scope_label}` : ''}
                    </span>
                </div>
            ),
        },
        {
            key: 'target_value',
            header: 'Target',
            sortable: true,
            className: 'text-right tabular-nums',
            cell: (row) => (
                <span>
                    {row.comparison_mode === 'at_most' ? '≤ ' : ''}
                    {formatNumber(row.target_value, row.unit === '%' || row.unit === 'menit' ? 1 : 0)} {row.unit}
                </span>
            ),
        },
        {
            key: 'actual_value',
            header: 'Realisasi',
            className: 'text-right font-medium tabular-nums',
            cell: (row) => `${formatNumber(row.actual_value, row.unit === '%' || row.unit === 'menit' ? 1 : 0)} ${row.unit}`,
        },
        {
            key: 'variance',
            header: 'Selisih',
            className: 'text-right tabular-nums',
            cell: (row) => {
                const sign = row.variance > 0 ? '+' : '';
                return `${sign}${formatNumber(row.variance, row.unit === '%' || row.unit === 'menit' ? 1 : 0)}`;
            },
        },
        {
            key: 'achievement_pct',
            header: 'Capaian',
            cell: (row) => (
                <div className="flex items-center gap-2">
                    <span className="w-12 text-right text-xs font-medium tabular-nums">{formatNumber(row.achievement_pct, 1)}%</span>
                    <StatusBadge label={progressLabel[row.progress_status]} tone={progressTone[row.progress_status]} />
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Persetujuan',
            sortable: true,
            cell: (row) => (
                <div className="flex items-center gap-1.5">
                    <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />
                    <span className="text-muted-foreground text-xs">v{row.version}</span>
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Target & Pencapaian" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Target & Pencapaian"
                    description="Perbandingan target mingguan dan bulanan terhadap realisasi donor, distribusi, pelayanan, serta kegiatan."
                    actions={
                        <>
                            <Button variant="outline" asChild className="print:hidden">
                                <Link href={route('targets.periods.index')}>
                                    <CalendarRange /> Periode Target
                                </Link>
                            </Button>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.export && (
                                <ExportButton
                                    href={route('targets.export')}
                                    query={{
                                        search: filters.search,
                                        period_id: filters.period_id ?? undefined,
                                        period_type: filters.period_type ?? undefined,
                                        group: filters.group ?? undefined,
                                        status: filters.status ?? undefined,
                                    }}
                                    formats={['xlsx', 'pdf', 'csv']}
                                />
                            )}
                            {can.create && (
                                <Button asChild className="print:hidden">
                                    <Link href={route('targets.create')}>
                                        <Plus /> Tambah Target
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Target sesuai filter</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(summary.total)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Target disetujui</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(summary.approved)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Sudah mencapai target</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(summary.achieved)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Rata-rata capaian</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(summary.avg_achievement_pct, 1)}%</span>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <TrendCard title="Tren Capaian Mingguan (6 Periode Terakhir)" points={trends.weekly} />
                    <TrendCard title="Tren Capaian Bulanan (6 Periode Terakhir)" points={trends.monthly} />
                </div>

                <div className="print:hidden">
                    <FilterBar
                        search={filters.search ?? ''}
                        searchPlaceholder="Cari judul target atau lokasi…"
                        onSearch={(search) => visit({ search: search || undefined })}
                        onReset={() => {
                            setPeriodId('');
                            setPeriodType('');
                            setGroup('');
                            setStatus('');
                            router.get(route('targets.index'));
                        }}
                    >
                        <NativeSelect aria-label="Periode" value={periodId} onChange={(e) => setPeriodId(e.target.value)} className="md:w-52">
                            <option value="">Semua periode</option>
                            {periods.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name} ({formatDate(p.starts_on)})
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            aria-label="Jenis periode"
                            value={periodType}
                            onChange={(e) => setPeriodType(e.target.value)}
                            className="md:w-36"
                        >
                            <option value="">Semua jenis</option>
                            {Object.entries(options.period_types).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect aria-label="Kelompok indikator" value={group} onChange={(e) => setGroup(e.target.value)} className="md:w-44">
                            <option value="">Semua kelompok</option>
                            {Object.entries(options.groups).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect aria-label="Status persetujuan" value={status} onChange={(e) => setStatus(e.target.value)} className="md:w-44">
                            <option value="">Semua status</option>
                            {Object.entries(options.statuses).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterBar>
                </div>

                <DataTable
                    columns={columns}
                    data={targets}
                    query={filters}
                    emptyTitle="Belum ada target pencapaian"
                    emptyDescription="Buat periode mingguan/bulanan terlebih dahulu, lalu tetapkan target indikatornya."
                />

                <section className="rounded-xl border p-4">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-sm font-semibold">Definisi &amp; Rumus Indikator</h2>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setShowFormulas(!showFormulas)} className="print:hidden">
                            {showFormulas ? 'Sembunyikan rumus' : 'Lihat rumus baku'}
                        </Button>
                    </div>
                    {showFormulas && (
                        <div className="mt-3 grid gap-2 text-xs md:grid-cols-2">
                            {metricDefinitions.map((m) => (
                                <div key={m.key} className="bg-muted/40 rounded-lg border p-3">
                                    <div className="font-semibold">
                                        {m.label}{' '}
                                        <span className="text-muted-foreground font-normal">
                                            ({m.group_label} · {m.unit})
                                        </span>
                                    </div>
                                    <p className="text-muted-foreground mt-1">{m.formula}</p>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
