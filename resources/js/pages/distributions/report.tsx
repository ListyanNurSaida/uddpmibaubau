import DateRangeFilter from '@/components/shared/date-range-filter';
import ExportButton from '@/components/shared/export-button';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Option } from '@/types/distribution';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';

type StatusBucket = { status: string; label: string; total: number };
type BreakdownBucket = { label: string; total: number };
type HospitalBreakdown = {
    label: string;
    total: number;
    dispatched: number;
    received: number;
    used: number;
    returned: number;
    discarded: number;
};

type Filters = {
    from: string;
    to: string;
    hospital_id: string;
    component_type_id: string;
    abo: string;
    hospital_status: string;
};

interface Props {
    report: {
        period: { from: string; to: string };
        total: number;
        unconfirmed: number;
        received: number;
        used: number;
        returned: number;
        returned_received: number;
        discarded: number;
        byHospitalStatus: StatusBucket[];
        byHospital: HospitalBreakdown[];
        byComponent: BreakdownBucket[];
        byBloodGroup: BreakdownBucket[];
    };
    filters: Filters;
    options: {
        hospitals: Array<{ id: number; name: string }>;
        components: Array<{ id: number; code: string; name: string }>;
        abo: string[];
        hospital_statuses: Option[];
    };
    can: {
        export: boolean;
        view_outflows: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pengeluaran Darah', href: '/distributions' },
    { title: 'Laporan Pemakaian', href: '/distributions/usage-report' },
];

function BarList({ title, rows, total }: { title: string; rows: BreakdownBucket[]; total: number }) {
    const max = Math.max(1, ...rows.map((row) => row.total));

    return (
        <section className="grid content-start gap-3 rounded-xl border p-5">
            <h2 className="font-semibold">{title}</h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground text-sm">Tidak ada data pada filter ini.</p>
            ) : (
                <table className="w-full text-sm">
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.label}>
                                <td className="w-2/5 py-1 pr-3 align-middle">{row.label}</td>
                                <td className="py-1 align-middle">
                                    <div className="bg-muted h-2.5 w-full rounded-sm">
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

export default function DistributionUsageReport({ report, filters, options, can }: Props) {
    const [local, setLocal] = useState<Filters>(filters);

    const submit = (overrides: Partial<Filters> = {}) => {
        const next = { ...local, ...overrides };
        router.get(route('distributions.report'), next, { preserveState: true, replace: true });
    };

    const summaryCards = [
        { title: 'Total Dikeluarkan', value: report.total, note: 'Kantong terserah terimakan' },
        { title: 'Belum Dikonfirmasi RS', value: report.unconfirmed, note: 'Menunggu konfirmasi penerimaan/pemakaian' },
        { title: 'Diterima RS', value: report.received, note: 'Tercatat diterima bank darah RS' },
        { title: 'Digunakan Pasien', value: report.used, note: 'Dikonfirmasi telah ditransfusikan' },
        { title: 'Dikembalikan ke UDD', value: report.returned, note: `${formatNumber(report.returned_received)} sudah diterima UDD` },
        { title: 'Dimusnahkan di RS', value: report.discarded, note: 'Memiliki alasan & bukti pemusnahan' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Pengeluaran &amp; Status Pemakaian" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laporan Pengeluaran & Status Pemakaian Darah"
                    description={`Periode ${formatDate(report.period.from)} – ${formatDate(report.period.to)}. Membedakan pengiriman dengan konfirmasi pemakaian aktual di rumah sakit.`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.view_outflows && (
                                <Button variant="outline" asChild className="print:hidden">
                                    <Link href={route('distributions.index', filters)}>
                                        <ArrowLeft /> Daftar Pengeluaran
                                    </Link>
                                </Button>
                            )}
                            <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                <Printer /> Cetak
                            </Button>
                            {can.export && (
                                <ExportButton href={route('distributions.report.export')} query={filters} formats={['xlsx', 'pdf', 'csv']} />
                            )}
                        </div>
                    }
                />

                <form
                    className="flex flex-wrap items-end gap-3 print:hidden"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    <DateRangeFilter
                        label="Periode pengeluaran"
                        value={{ from: local.from || undefined, to: local.to || undefined }}
                        onChange={(range) => setLocal((prev) => ({ ...prev, from: range.from ?? '', to: range.to ?? '' }))}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="r-hospital">Rumah sakit</Label>
                        <NativeSelect
                            id="r-hospital"
                            value={local.hospital_id}
                            onChange={(event) => {
                                const hospital_id = event.target.value;
                                setLocal((prev) => ({ ...prev, hospital_id }));
                                submit({ hospital_id });
                            }}
                        >
                            <option value="">Semua RS</option>
                            {options.hospitals.map((hospital) => (
                                <option key={hospital.id} value={hospital.id}>
                                    {hospital.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="r-component">Komponen</Label>
                        <NativeSelect
                            id="r-component"
                            value={local.component_type_id}
                            onChange={(event) => {
                                const component_type_id = event.target.value;
                                setLocal((prev) => ({ ...prev, component_type_id }));
                                submit({ component_type_id });
                            }}
                        >
                            <option value="">Semua komponen</option>
                            {options.components.map((component) => (
                                <option key={component.id} value={component.id}>
                                    {component.code}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="r-abo">Gol. darah</Label>
                        <NativeSelect
                            id="r-abo"
                            value={local.abo}
                            onChange={(event) => {
                                const abo = event.target.value;
                                setLocal((prev) => ({ ...prev, abo }));
                                submit({ abo });
                            }}
                        >
                            <option value="">Semua</option>
                            {options.abo.map((abo) => (
                                <option key={abo} value={abo}>
                                    {abo}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button type="submit">Terapkan</Button>
                </form>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {summaryCards.map((card) => (
                        <div key={card.title} className="grid gap-1 rounded-xl border p-4">
                            <span className="text-muted-foreground text-xs">{card.title}</span>
                            <span className="text-2xl font-semibold tabular-nums">{formatNumber(card.value)}</span>
                            <span className="text-muted-foreground text-xs">{card.note}</span>
                        </div>
                    ))}
                </div>

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Rincian Status Pemakaian per Rumah Sakit</h2>
                    {report.byHospital.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada pengeluaran pada periode dan filter yang dipilih.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left text-xs">
                                        <th className="py-2 pr-4">Rumah Sakit</th>
                                        <th className="px-2 py-2 text-right">Total</th>
                                        <th className="px-2 py-2 text-right">Belum Konfirmasi</th>
                                        <th className="px-2 py-2 text-right">Diterima</th>
                                        <th className="px-2 py-2 text-right">Digunakan</th>
                                        <th className="px-2 py-2 text-right">Dikembalikan</th>
                                        <th className="py-2 pl-2 text-right">Dimusnahkan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.byHospital.map((row) => (
                                        <tr key={row.label} className="border-b last:border-0">
                                            <td className="py-2 pr-4 font-medium">{row.label}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{formatNumber(row.total)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{formatNumber(row.dispatched)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{formatNumber(row.received)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{formatNumber(row.used)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{formatNumber(row.returned)}</td>
                                            <td className="py-2 pl-2 text-right tabular-nums">{formatNumber(row.discarded)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <div className="grid gap-4 md:grid-cols-2">
                    <BarList title="Rekap Status Pemakaian" rows={report.byHospitalStatus} total={report.total} />
                    <BarList title="Per Komponen Darah" rows={report.byComponent} total={report.total} />
                    <BarList title="Per Golongan Darah" rows={report.byBloodGroup} total={report.total} />
                </div>
            </div>
        </AppLayout>
    );
}
