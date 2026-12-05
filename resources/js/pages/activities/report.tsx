import ExportButton from '@/components/shared/export-button';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';

interface Props {
    report: {
        period: { from: string; to: string };
        summary: Record<string, number>;
        byCategory: Array<{
            label: string;
            total: number;
            published: number;
            target_participants: number;
            actual_participants: number;
            target_bags: number;
            actual_bags: number;
        }>;
        byStatus: Array<{ status: string; label: string; total: number }>;
        rows: Array<{
            id: number;
            code: string;
            title: string;
            category: string;
            starts_at: string;
            location_name: string;
            responsible: string;
            target_participants: number;
            actual_participants: number;
            target_bags: number;
            actual_bags: number;
            status: string;
            status_label: string;
        }>;
    };
    filters: {
        from: string;
        to: string;
        category_id?: number | null;
        status?: string | null;
        target_period_id?: number | null;
    };
    options: {
        statuses: Record<string, string>;
        categories: Array<{ id: number; name: string }>;
        periods: Array<{ id: number; name: string }>;
    };
    can: { export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kegiatan & Dokumentasi', href: '/activities' },
    { title: 'Laporan Realisasi', href: '/activities/report' },
];

export default function ActivityReport({ report, filters, options, can }: Props) {
    const [state, setState] = useState({
        from: filters.from,
        to: filters.to,
        category_id: filters.category_id ? String(filters.category_id) : '',
        status: filters.status ?? '',
        target_period_id: filters.target_period_id ? String(filters.target_period_id) : '',
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Kegiatan & Pencapaian" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laporan Kegiatan & Realisasi"
                    description={`Periode ${formatDate(report.period.from)} – ${formatDate(report.period.to)}. Gunakan Cetak untuk PDF via browser atau Ekspor CSV untuk Excel.`}
                    actions={
                        <>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                    <Printer /> Cetak / PDF
                                </Button>
                            )}
                            {can.export && (
                                <ExportButton
                                    href={route('activities.report.export')}
                                    query={{
                                        from: filters.from,
                                        to: filters.to,
                                        category_id: filters.category_id ?? undefined,
                                        status: filters.status ?? undefined,
                                        target_period_id: filters.target_period_id ?? undefined,
                                    }}
                                    formats={['xlsx', 'pdf', 'csv']}
                                />
                            )}
                        </>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 print:hidden">
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-from">Dari</Label>
                        <Input id="rep-from" type="date" value={state.from} onChange={(e) => setState({ ...state, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-to">Sampai</Label>
                        <Input id="rep-to" type="date" value={state.to} onChange={(e) => setState({ ...state, to: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-cat">Kategori</Label>
                        <NativeSelect id="rep-cat" value={state.category_id} onChange={(e) => setState({ ...state, category_id: e.target.value })}>
                            <option value="">Semua kategori</option>
                            {options.categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="rep-status">Status</Label>
                        <NativeSelect id="rep-status" value={state.status} onChange={(e) => setState({ ...state, status: e.target.value })}>
                            <option value="">Semua status</option>
                            {Object.entries(options.statuses).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button
                        onClick={() =>
                            router.get(
                                route('activities.report'),
                                {
                                    from: state.from,
                                    to: state.to,
                                    category_id: state.category_id || undefined,
                                    status: state.status || undefined,
                                    target_period_id: state.target_period_id || undefined,
                                },
                                { preserveState: true },
                            )
                        }
                    >
                        Tampilkan
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Total Kegiatan</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(report.summary.total_activities)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Terbit / Arsip</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(report.summary.published_activities)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Peserta (Realisasi / Target)</span>
                        <span className="text-2xl font-semibold tabular-nums">
                            {formatNumber(report.summary.actual_participants)} / {formatNumber(report.summary.target_participants)}
                        </span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Kantong (Realisasi / Target)</span>
                        <span className="text-2xl font-semibold tabular-nums">
                            {formatNumber(report.summary.actual_bags)} / {formatNumber(report.summary.target_bags)}
                        </span>
                    </div>
                </div>

                <section className="overflow-hidden rounded-xl border">
                    <h2 className="bg-muted/50 px-4 py-2 text-sm font-semibold">Rekap per Kategori</h2>
                    {report.byCategory.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-3 text-sm">Tidak ada kegiatan pada periode ini.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Kategori</th>
                                    <th className="px-4 py-2 text-right font-medium">Kegiatan</th>
                                    <th className="px-4 py-2 text-right font-medium">Terbit/Arsip</th>
                                    <th className="px-4 py-2 text-right font-medium">Peserta (Real/Target)</th>
                                    <th className="px-4 py-2 text-right font-medium">Kantong (Real/Target)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {report.byCategory.map((row) => (
                                    <tr key={row.label}>
                                        <td className="px-4 py-2">{row.label}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">{formatNumber(row.total)}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">{formatNumber(row.published)}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {formatNumber(row.actual_participants)} / {formatNumber(row.target_participants)}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {formatNumber(row.actual_bags)} / {formatNumber(row.target_bags)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <h2 className="bg-muted/50 px-4 py-2 text-sm font-semibold">Daftar Kegiatan</h2>
                    {report.rows.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-3 text-sm">Tidak ada kegiatan pada periode ini.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Kode &amp; Judul</th>
                                    <th className="px-4 py-2 font-medium">Tanggal &amp; Lokasi</th>
                                    <th className="px-4 py-2 font-medium">Penanggung Jawab</th>
                                    <th className="px-4 py-2 text-right font-medium">Peserta</th>
                                    <th className="px-4 py-2 text-right font-medium">Kantong</th>
                                    <th className="px-4 py-2 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {report.rows.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-4 py-2">
                                            <Link href={route('activities.show', row.id)} className="text-primary font-medium hover:underline">
                                                {row.code} — {row.title}
                                            </Link>
                                            <div className="text-muted-foreground text-xs">{row.category}</div>
                                        </td>
                                        <td className="px-4 py-2 text-xs">
                                            <div>{formatDate(row.starts_at)}</div>
                                            <div className="text-muted-foreground">{row.location_name}</div>
                                        </td>
                                        <td className="px-4 py-2 text-xs">{row.responsible}</td>
                                        <td className="px-4 py-2 text-right text-xs tabular-nums">
                                            {formatNumber(row.actual_participants)} / {formatNumber(row.target_participants)}
                                        </td>
                                        <td className="px-4 py-2 text-right text-xs tabular-nums">
                                            {formatNumber(row.actual_bags)} / {formatNumber(row.target_bags)}
                                        </td>
                                        <td className="px-4 py-2">
                                            <StatusBadge label={row.status_label} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
