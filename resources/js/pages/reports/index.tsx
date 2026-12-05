import ChartCard, { type ChartCardData } from '@/components/reporting/charts';
import ExportButton from '@/components/shared/export-button';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Download, FileSpreadsheet, Printer } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface ExportJobRow {
    id: number;
    module: string;
    title: string;
    format: string;
    status: string;
    row_count: number;
    filename: string | null;
    created_at: string;
    download_url: string | null;
}

interface Props {
    analytics: {
        period: { from: string; to: string; label: string; granularity: string };
        summary: {
            unique_donors: number;
            completed_donations: number;
            dispatched_units: number;
            available_stock: number;
            low_logistic_items: number;
        };
        charts: ChartCardData[];
    };
    filters: {
        from: string;
        to: string;
        granularity: string;
        hospital_id: number | null;
        blood_group: string | null;
        category_id: number | null;
    };
    options: {
        granularities: Record<string, string>;
        hospitals: Array<{ id: number; name: string }>;
        blood_groups: string[];
        activity_categories: Array<{ id: number; name: string }>;
        formats: Record<string, string>;
    };
    exportableModules: Array<{ key: string; label: string }>;
    recentExports: ExportJobRow[];
    can: { export: boolean; print: boolean; auditExport: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pusat Laporan & Grafik', href: '/reports' }];

const exportStatusTone: Record<string, StatusTone> = {
    pending: 'warning',
    processing: 'info',
    completed: 'success',
    failed: 'danger',
};

export default function ReportIndex({ analytics, filters, options, exportableModules, recentExports, can }: Props) {
    const [state, setState] = useState({
        from: filters.from,
        to: filters.to,
        granularity: filters.granularity,
        hospital_id: filters.hospital_id ? String(filters.hospital_id) : '',
        blood_group: filters.blood_group ?? '',
        category_id: filters.category_id ? String(filters.category_id) : '',
    });

    const queueForm = useForm({
        module: exportableModules[0]?.key ?? 'donors',
        format: 'xlsx',
        from: filters.from,
        to: filters.to,
    });

    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            route('reports.index'),
            {
                from: state.from,
                to: state.to,
                granularity: state.granularity,
                hospital_id: state.hospital_id || undefined,
                blood_group: state.blood_group || undefined,
                category_id: state.category_id || undefined,
            },
            { preserveState: true },
        );
    };

    const submitQueue = (e: FormEvent) => {
        e.preventDefault();
        queueForm.post(route('reports.exports.store'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pusat Laporan & Grafik" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pusat Laporan, Grafik & Ekspor"
                    description={`Periode ${analytics.period.label}. Grafik dilengkapi definisi metrik, rentang tanggal, dan drill-down sesuai izin.`}
                    actions={
                        <>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.export && (
                                <ExportButton
                                    href={route('reports.export')}
                                    query={{
                                        from: filters.from,
                                        to: filters.to,
                                        granularity: filters.granularity,
                                        hospital_id: filters.hospital_id ?? undefined,
                                        blood_group: filters.blood_group ?? undefined,
                                        category_id: filters.category_id ?? undefined,
                                    }}
                                    formats={['xlsx', 'pdf', 'csv']}
                                />
                            )}
                            {can.auditExport && <ExportButton href={route('audit.export')} formats={['xlsx', 'pdf', 'csv']} />}
                        </>
                    }
                />

                <form onSubmit={applyFilters} className="flex flex-wrap items-end gap-3 rounded-xl border p-4 print:hidden">
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-from">Dari</Label>
                        <Input id="rep-from" type="date" value={state.from} onChange={(e) => setState({ ...state, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-to">Sampai</Label>
                        <Input id="rep-to" type="date" value={state.to} onChange={(e) => setState({ ...state, to: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-gran">Interval Tren</Label>
                        <NativeSelect id="rep-gran" value={state.granularity} onChange={(e) => setState({ ...state, granularity: e.target.value })}>
                            {Object.entries(options.granularities).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-rs">Rumah Sakit</Label>
                        <NativeSelect id="rep-rs" value={state.hospital_id} onChange={(e) => setState({ ...state, hospital_id: e.target.value })}>
                            <option value="">Semua RS</option>
                            {options.hospitals.map((h) => (
                                <option key={h.id} value={h.id}>
                                    {h.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-abo">Gol. Darah</Label>
                        <NativeSelect id="rep-abo" value={state.blood_group} onChange={(e) => setState({ ...state, blood_group: e.target.value })}>
                            <option value="">Semua</option>
                            {options.blood_groups.map((bg) => (
                                <option key={bg} value={bg}>
                                    {bg}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-cat">Kategori Kegiatan</Label>
                        <NativeSelect id="rep-cat" value={state.category_id} onChange={(e) => setState({ ...state, category_id: e.target.value })}>
                            <option value="">Semua</option>
                            {options.activity_categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button type="submit">Tampilkan</Button>
                </form>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Pendonor Unik</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(analytics.summary.unique_donors)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Donasi Berhasil</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(analytics.summary.completed_donations)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Unit Disalurkan</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(analytics.summary.dispatched_units)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Stok Tersedia</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(analytics.summary.available_stock)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Logistik &lt; Min</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(analytics.summary.low_logistic_items)}</span>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {analytics.charts.map((chart) => (
                        <ChartCard key={chart.key} chart={chart} />
                    ))}
                </div>

                {exportableModules.length > 0 && (
                    <section className="grid gap-4 rounded-xl border p-4 print:hidden">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <FileSpreadsheet className="text-primary size-4" /> Antrean Ekspor Data Besar (Queue)
                        </div>
                        <form onSubmit={submitQueue} className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="q-mod">Modul Data</Label>
                                <NativeSelect id="q-mod" value={queueForm.data.module} onChange={(e) => queueForm.setData('module', e.target.value)}>
                                    {exportableModules.map((mod) => (
                                        <option key={mod.key} value={mod.key}>
                                            {mod.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="q-fmt">Format</Label>
                                <NativeSelect id="q-fmt" value={queueForm.data.format} onChange={(e) => queueForm.setData('format', e.target.value)}>
                                    {Object.entries(options.formats).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="q-from">Dari</Label>
                                <Input
                                    id="q-from"
                                    type="date"
                                    value={queueForm.data.from}
                                    onChange={(e) => queueForm.setData('from', e.target.value)}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="q-to">Sampai</Label>
                                <Input id="q-to" type="date" value={queueForm.data.to} onChange={(e) => queueForm.setData('to', e.target.value)} />
                            </div>
                            <Button type="submit" disabled={queueForm.processing}>
                                Proses Ekspor di Antrean
                            </Button>
                        </form>

                        {recentExports.length > 0 && (
                            <div className="divide-y text-sm">
                                {recentExports.map((exp) => (
                                    <div key={exp.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                        <div>
                                            <div className="font-medium">
                                                {exp.title} ({exp.format.toUpperCase()})
                                            </div>
                                            <div className="text-muted-foreground text-xs">
                                                {formatDateTime(exp.created_at)} · {formatNumber(exp.row_count)} baris
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusBadge label={exp.status} tone={exportStatusTone[exp.status] ?? 'neutral'} />
                                            {exp.download_url && (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={exp.download_url}>
                                                        <Download /> Unduh
                                                    </a>
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
