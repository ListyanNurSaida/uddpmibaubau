import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber, formatTime } from '@/lib/format';
import { type BreadcrumbItem, type Option } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface RecapRow {
    employee_id: number;
    employee_number: string;
    name: string;
    work_unit: string | null;
    present: number;
    late: number;
    late_minutes: number;
    permission: number;
    sick: number;
    annual: number;
    official_duty: number;
    absent: number;
}

interface DailyRow {
    id: number;
    employee: { id: number; name: string; employee_number: string } | null;
    shift: string | null;
    status: string;
    status_label: string;
    late_minutes: number;
    check_in_at: string | null;
    check_out_at: string | null;
    check_in_distance_m: number | null;
    source: string;
    check_in_photo_url: string | null;
    check_out_photo_url: string | null;
}

interface Props {
    today: {
        active_employees: number;
        checked_in: number;
        late: number;
        on_leave: number;
        not_checked_in: number;
        is_working_day: boolean;
        holiday: string | null;
    };
    recap: { period: { start: string; end: string; working_days: number }; rows: RecapRow[]; totals: Record<string, number> };
    daily: DailyRow[];
    filters: { month: string; date: string; work_unit_id: string; search: string };
    workUnits: Option[];
    can: { export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rekap Absensi', href: '/attendance/recap' }];

const recapColumns: Array<{ key: keyof RecapRow; label: string }> = [
    { key: 'present', label: 'Hadir' },
    { key: 'late', label: 'Terlambat' },
    { key: 'late_minutes', label: 'Menit Terlambat' },
    { key: 'permission', label: 'Izin' },
    { key: 'sick', label: 'Sakit' },
    { key: 'annual', label: 'Cuti' },
    { key: 'official_duty', label: 'Dinas Luar' },
    { key: 'absent', label: 'Tanpa Ket.' },
];

function StatCard({ label, value, tone }: { label: string; value: number; tone?: string }) {
    return (
        <div className="rounded-xl border p-4">
            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
            <p className={`mt-1 text-3xl font-bold tabular-nums ${tone ?? ''}`}>{formatNumber(value)}</p>
        </div>
    );
}

export default function AttendanceRecap({ today, recap, daily, filters, workUnits, can }: Props) {
    const [form, setForm] = useState(filters);

    const apply: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('attendance.recap'), form, { preserveState: true, replace: true });
    };

    const exportUrl = `${route('attendance.recap.export')}?${new URLSearchParams({ month: filters.month, work_unit_id: filters.work_unit_id, search: filters.search }).toString()}`;
    const monthLabel = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date(`${filters.month}-01T00:00:00`));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekap Absensi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard & Rekap Absensi"
                    description="Ringkasan kehadiran hari ini dan rekap bulanan per pegawai."
                    actions={
                        <div className="no-print flex gap-2">
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()}>
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV (Excel)
                                    </a>
                                </Button>
                            )}
                        </div>
                    }
                />

                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5" aria-label="Ringkasan hari ini">
                    <StatCard label="Pegawai aktif" value={today.active_employees} />
                    <StatCard label="Sudah absen" value={today.checked_in} tone="text-stock-safe" />
                    <StatCard label="Terlambat" value={today.late} tone="text-stock-low" />
                    <StatCard label="Izin/Sakit/Cuti/Dinas" value={today.on_leave} tone="text-sky-600" />
                    <StatCard label="Belum absen" value={today.is_working_day ? today.not_checked_in : 0} tone="text-stock-critical" />
                </section>
                {!today.is_working_day && (
                    <p className="text-muted-foreground -mt-2 text-sm">Hari ini bukan hari kerja{today.holiday ? ` (${today.holiday})` : ''}.</p>
                )}

                <form onSubmit={apply} className="no-print flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-end">
                    <div className="grid gap-1.5">
                        <Label htmlFor="month">Bulan rekap</Label>
                        <Input id="month" type="month" value={form.month} onChange={(e) => setForm({ ...form, month: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="date">Tanggal harian</Label>
                        <Input id="date" type="date" value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5 md:w-56">
                        <Label htmlFor="work_unit_id">Unit kerja</Label>
                        <NativeSelect
                            id="work_unit_id"
                            value={form.work_unit_id}
                            onChange={(e) => setForm({ ...form, work_unit_id: e.target.value })}
                        >
                            <option value="">Semua unit</option>
                            {workUnits.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {unit.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-56">
                        <Label htmlFor="search">Cari pegawai</Label>
                        <Input
                            id="search"
                            value={form.search}
                            onChange={(e) => setForm({ ...form, search: e.target.value })}
                            placeholder="Nama / nomor pegawai"
                        />
                    </div>
                    <Button type="submit">Terapkan</Button>
                </form>

                <section className="grid gap-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 className="font-semibold">Rekap {monthLabel}</h2>
                        <p className="text-muted-foreground text-sm">
                            {recap.period.working_days} hari kerja terhitung (s.d. kemarin, tanpa hari libur)
                        </p>
                    </div>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Pegawai</th>
                                    <th className="px-4 py-3 font-medium">Unit</th>
                                    {recapColumns.map((column) => (
                                        <th key={column.key} className="px-3 py-3 text-right font-medium whitespace-nowrap">
                                            {column.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {recap.rows.map((row) => (
                                    <tr key={row.employee_id} className="border-t">
                                        <td className="px-4 py-2.5">
                                            <span className="font-medium">{row.name}</span>
                                            <span className="text-muted-foreground block text-xs">{row.employee_number}</span>
                                        </td>
                                        <td className="px-4 py-2.5">{row.work_unit ?? '-'}</td>
                                        {recapColumns.map((column) => (
                                            <td
                                                key={column.key}
                                                className={`px-3 py-2.5 text-right tabular-nums ${column.key === 'absent' && row.absent > 0 ? 'text-stock-critical font-semibold' : ''}`}
                                            >
                                                {formatNumber(row[column.key] as number)}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                                {recap.rows.length === 0 && (
                                    <tr>
                                        <td colSpan={recapColumns.length + 2} className="text-muted-foreground px-4 py-8 text-center">
                                            Tidak ada pegawai aktif yang sesuai filter.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            {recap.rows.length > 0 && (
                                <tfoot className="bg-muted/30 border-t font-semibold">
                                    <tr>
                                        <td className="px-4 py-2.5" colSpan={2}>
                                            Total
                                        </td>
                                        {recapColumns.map((column) => (
                                            <td key={column.key} className="px-3 py-2.5 text-right tabular-nums">
                                                {formatNumber(recap.totals[column.key])}
                                            </td>
                                        ))}
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </section>

                <section className="grid gap-3">
                    <h2 className="font-semibold">Absensi Harian — {formatDate(filters.date)}</h2>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Pegawai</th>
                                    <th className="px-4 py-3 font-medium">Shift</th>
                                    <th className="px-4 py-3 font-medium">Masuk</th>
                                    <th className="px-4 py-3 font-medium">Pulang</th>
                                    <th className="px-4 py-3 font-medium">Jarak</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="no-print px-4 py-3 font-medium">Foto</th>
                                </tr>
                            </thead>
                            <tbody>
                                {daily.map((row) => (
                                    <tr key={row.id} className="border-t">
                                        <td className="px-4 py-2.5 font-medium">{row.employee?.name}</td>
                                        <td className="px-4 py-2.5">{row.shift ?? '-'}</td>
                                        <td className="px-4 py-2.5 tabular-nums">{formatTime(row.check_in_at)}</td>
                                        <td className="px-4 py-2.5 tabular-nums">{formatTime(row.check_out_at)}</td>
                                        <td className="px-4 py-2.5">
                                            {row.check_in_distance_m !== null ? `${formatNumber(row.check_in_distance_m)} m` : '-'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <div className="flex flex-wrap gap-1">
                                                <StatusBadge
                                                    label={row.late_minutes > 0 ? `${row.status_label} ${row.late_minutes} mnt` : row.status_label}
                                                    tone={row.status === 'late' ? 'warning' : 'success'}
                                                />
                                                {row.source === 'correction' && <StatusBadge label="Koreksi" tone="info" />}
                                            </div>
                                        </td>
                                        <td className="no-print px-4 py-2.5">
                                            <div className="flex gap-2 text-xs">
                                                {row.check_in_photo_url && (
                                                    <a
                                                        className="text-primary hover:underline"
                                                        href={row.check_in_photo_url}
                                                        target="_blank"
                                                        rel="noopener"
                                                    >
                                                        Masuk
                                                    </a>
                                                )}
                                                {row.check_out_photo_url && (
                                                    <a
                                                        className="text-primary hover:underline"
                                                        href={row.check_out_photo_url}
                                                        target="_blank"
                                                        rel="noopener"
                                                    >
                                                        Pulang
                                                    </a>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {daily.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="text-muted-foreground px-4 py-8 text-center">
                                            Belum ada absensi pada tanggal ini.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
