import DateRangeFilter from '@/components/shared/date-range-filter';
import EmptyState from '@/components/shared/empty-state';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useState } from 'react';

type Bucket = { label: string; total: number; status?: string };

interface Props {
    report: {
        period: { from: string; to: string };
        total: number;
        byHospital: Bucket[];
        byComponent: Bucket[];
        byBloodGroup: Bucket[];
        byHospitalStatus: Bucket[];
        requests: { total: number; byStatus: Bucket[] };
    };
    filters: { from: string; to: string };
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Permintaan Darah', href: '/requests' },
    { title: 'Laporan Distribusi', href: '/requests/report' },
];

function Breakdown({ title, rows, total }: { title: string; rows: Bucket[]; total: number }) {
    const max = Math.max(1, ...rows.map((row) => row.total));

    return (
        <section className="grid content-start gap-3 rounded-xl border p-5">
            <h2 className="font-semibold">{title}</h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground text-sm">Tidak ada data.</p>
            ) : (
                <table className="w-full text-sm">
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.label}>
                                <td className="w-2/5 py-1 pr-3 align-middle">{row.label}</td>
                                <td className="py-1 align-middle">
                                    <div className="bg-muted h-2.5 w-full rounded-sm" title={`${row.label}: ${row.total}`}>
                                        <div className="bg-primary h-2.5 rounded-r-sm" style={{ width: `${(row.total / max) * 100}%` }} />
                                    </div>
                                </td>
                                <td className="w-24 py-1 pl-3 text-right whitespace-nowrap tabular-nums">
                                    {formatNumber(row.total)}
                                    <span className="text-muted-foreground text-xs"> ({total > 0 ? Math.round((row.total / total) * 100) : 0}%)</span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

export default function DistributionReport({ report, filters, can }: Props) {
    const [range, setRange] = useState(filters);
    const exportUrl = `${route('requests.report.export')}?${new URLSearchParams(filters).toString()}`;
    const used = report.byHospitalStatus.find((row) => row.status === 'used')?.total ?? 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Distribusi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laporan Distribusi Darah"
                    description={`Periode ${formatDate(report.period.from)} – ${formatDate(report.period.to)}. Dihitung dari kantong yang benar-benar diserahterimakan.`}
                    actions={
                        <>
                            <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                <Printer /> Cetak
                            </Button>
                            {can.export && (
                                <Button variant="outline" asChild className="print:hidden">
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                        </>
                    }
                />
                <form
                    className="flex flex-wrap items-end gap-3 print:hidden"
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(route('requests.report'), range, { preserveState: true, replace: true });
                    }}
                >
                    <DateRangeFilter
                        value={range}
                        onChange={(value) => setRange({ from: value.from ?? '', to: value.to ?? '' })}
                        label="Tanggal serah terima"
                    />
                    <Button type="submit">Terapkan</Button>
                </form>

                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        ['Kantong terdistribusi', report.total],
                        ['Dikonfirmasi digunakan RS', used],
                        ['Permintaan masuk', report.requests.total],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-xl border p-5">
                            <p className="text-muted-foreground text-sm">{label}</p>
                            <p className="text-3xl font-bold tabular-nums">{formatNumber(Number(value))}</p>
                        </div>
                    ))}
                </div>

                {report.total === 0 && report.requests.total === 0 ? (
                    <EmptyState title="Belum ada distribusi pada periode ini" />
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Breakdown title="Per rumah sakit" rows={report.byHospital} total={report.total} />
                        <Breakdown title="Per komponen" rows={report.byComponent} total={report.total} />
                        <Breakdown title="Per golongan darah" rows={report.byBloodGroup} total={report.total} />
                        <Breakdown title="Status di rumah sakit" rows={report.byHospitalStatus} total={report.total} />
                        <Breakdown title="Status permintaan (tanggal masuk)" rows={report.requests.byStatus} total={report.requests.total} />
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    “Dikonfirmasi digunakan” hanya menghitung kantong yang dinyatakan rumah sakit telah ditransfusikan; kantong terkirim tanpa
                    konfirmasi tetap berstatus Dikirim/Diterima.
                </p>
            </div>
        </AppLayout>
    );
}
