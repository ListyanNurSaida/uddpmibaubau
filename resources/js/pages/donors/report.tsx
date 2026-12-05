import DailyDonationChart, { type DailyPoint } from '@/components/donor/daily-donation-chart';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useState } from 'react';

interface CrossRow {
    label: string;
    voluntary: number;
    replacement: number;
    total: number;
}

interface Props {
    report: {
        period: { from: string; to: string };
        summary: Record<string, number>;
        byBloodGroup: CrossRow[];
        byGender: CrossRow[];
        byLocation: CrossRow[];
        screeningDecisions: CrossRow[];
        daily: DailyPoint[];
        reactions: { total: number; by_severity: Array<{ label: string; total: number }>; by_type: Array<{ label: string; total: number }> };
    };
    filters: { from: string; to: string };
    categories: Record<string, string>;
    can: { export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Laporan Donor', href: '/donors/report' }];

function Stat({ label, value, hint }: { label: string; value: number; hint?: string }) {
    return (
        <div className="grid gap-1 rounded-xl border p-4">
            <span className="text-muted-foreground text-xs">{label}</span>
            <span className="text-2xl font-semibold tabular-nums">{formatNumber(value)}</span>
            {hint && <span className="text-muted-foreground text-xs">{hint}</span>}
        </div>
    );
}

function CrossTable({ title, rows, categories }: { title: string; rows: CrossRow[]; categories: Record<string, string> }) {
    return (
        <section className="break-inside-avoid overflow-hidden rounded-xl border">
            <h3 className="bg-muted/50 px-4 py-2 text-sm font-semibold">{title}</h3>
            {rows.length === 0 ? (
                <p className="text-muted-foreground px-4 py-3 text-sm">Tidak ada data.</p>
            ) : (
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr>
                            <th className="px-4 py-2 font-medium" />
                            <th className="px-4 py-2 text-right font-medium">{categories.voluntary}</th>
                            <th className="px-4 py-2 text-right font-medium">{categories.replacement}</th>
                            <th className="px-4 py-2 text-right font-medium">Total</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => (
                            <tr key={row.label}>
                                <td className="px-4 py-2">{row.label}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{row.voluntary}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{row.replacement}</td>
                                <td className="px-4 py-2 text-right font-medium tabular-nums">{row.total}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

export default function DonorReport({ report, filters, categories, can }: Props) {
    const [range, setRange] = useState(filters);
    const [showTable, setShowTable] = useState(false);
    const s = report.summary;
    const share = s.donations > 0 ? Math.round((s.voluntary / s.donations) * 100) : 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Donor" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laporan Donor Sukarela & Pengganti"
                    description={`Periode ${formatDate(report.period.from)} – ${formatDate(report.period.to)}. Donasi berhasil = pengambilan berstatus selesai.`}
                    actions={
                        <>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.export && (
                                <Button variant="outline" asChild className="print:hidden">
                                    <a href={`${route('donors.report.export')}?${new URLSearchParams(filters).toString()}`}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 print:hidden">
                    <div className="grid gap-1.5">
                        <Label htmlFor="r-from">Dari</Label>
                        <Input id="r-from" type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="r-to">Sampai</Label>
                        <Input id="r-to" type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                    </div>
                    <Button onClick={() => router.get(route('donors.report'), range, { preserveState: true })}>Tampilkan</Button>
                    <span className="text-muted-foreground text-xs">Maksimal 366 hari.</span>
                </div>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Stat label="Donasi berhasil" value={s.donations} hint={`${formatNumber(s.volume_ml)} ml terkumpul`} />
                    <Stat label={categories.voluntary} value={s.voluntary} hint={`${share}% dari donasi berhasil`} />
                    <Stat label={categories.replacement} value={s.replacement} />
                    <Stat label="Pendonor pertama kali" value={s.first_time_donors} hint={`dari ${formatNumber(s.unique_donors)} pendonor unik`} />
                    <Stat label="Skrining" value={s.screenings} />
                    <Stat label="Penangguhan/tidak layak" value={s.deferrals} />
                    <Stat
                        label="Pengambilan tidak tuntas"
                        value={s.incomplete}
                        hint={s.voided > 0 ? `${s.voided} dibatalkan (tidak dihitung)` : undefined}
                    />
                    <Stat label="Registrasi pendonor baru" value={s.new_registrations} />
                </div>

                <section className="grid break-inside-avoid gap-3 rounded-xl border p-5">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-semibold">Donasi berhasil per hari</h2>
                        <Button size="sm" variant="ghost" onClick={() => setShowTable(!showTable)} className="print:hidden">
                            {showTable ? 'Tampilkan grafik' : 'Tampilkan tabel'}
                        </Button>
                    </div>
                    {showTable ? (
                        <div className="max-h-80 overflow-y-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-background text-muted-foreground sticky top-0 text-left text-xs">
                                    <tr>
                                        <th className="py-2 font-medium">Tanggal</th>
                                        <th className="py-2 text-right font-medium">{categories.voluntary}</th>
                                        <th className="py-2 text-right font-medium">{categories.replacement}</th>
                                        <th className="py-2 text-right font-medium">Total</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {report.daily.map((day) => (
                                        <tr key={day.date}>
                                            <td className="py-1.5">{formatDate(day.date)}</td>
                                            <td className="py-1.5 text-right tabular-nums">{day.voluntary}</td>
                                            <td className="py-1.5 text-right tabular-nums">{day.replacement}</td>
                                            <td className="py-1.5 text-right font-medium tabular-nums">{day.total}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <DailyDonationChart data={report.daily} labels={categories} />
                    )}
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <CrossTable title="Golongan darah pendonor" rows={report.byBloodGroup} categories={categories} />
                    <CrossTable title="Jenis kelamin" rows={report.byGender} categories={categories} />
                    <CrossTable title="Lokasi pengambilan" rows={report.byLocation} categories={categories} />
                    <CrossTable title="Keputusan skrining" rows={report.screeningDecisions} categories={categories} />
                </div>

                <section className="grid break-inside-avoid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Reaksi donor ({report.reactions.total})</h2>
                    {report.reactions.total === 0 ? (
                        <p className="text-muted-foreground text-sm">Tidak ada reaksi tercatat pada periode ini.</p>
                    ) : (
                        <div className="grid gap-6 text-sm md:grid-cols-2">
                            <dl className="grid gap-1">
                                <dt className="text-muted-foreground text-xs">Menurut jenis</dt>
                                {report.reactions.by_type.map((item) => (
                                    <dd key={item.label} className="flex justify-between border-b py-1">
                                        <span>{item.label}</span>
                                        <span className="tabular-nums">{item.total}</span>
                                    </dd>
                                ))}
                            </dl>
                            <dl className="grid gap-1">
                                <dt className="text-muted-foreground text-xs">Menurut tingkat keparahan</dt>
                                {report.reactions.by_severity.map((item) => (
                                    <dd key={item.label} className="flex justify-between border-b py-1">
                                        <span>{item.label}</span>
                                        <span className="tabular-nums">{item.total}</span>
                                    </dd>
                                ))}
                            </dl>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
