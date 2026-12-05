import CameraCapture from '@/components/attendance/camera-capture';
import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import EmptyState from '@/components/shared/empty-state';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { useGeolocation } from '@/hooks/use-geolocation';
import { useServerClock } from '@/hooks/use-server-clock';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatTime, timezoneAbbreviation } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, Image as ImageIcon, LoaderCircle, LogIn, LogOut, MapPin, UserX } from 'lucide-react';
import { useMemo, useState } from 'react';

export interface AttendanceRow extends Record<string, unknown> {
    id: number;
    work_date: string;
    shift: string | null;
    status: 'present' | 'late';
    status_label: string;
    late_minutes: number;
    check_in_at: string | null;
    check_out_at: string | null;
    check_in_distance_m: number | null;
    check_out_distance_m: number | null;
    source: string;
    check_in_photo_url: string | null;
    check_out_photo_url: string | null;
}

interface Props {
    employee: { id: number; name: string } | null;
    serverTime: string;
    timezone?: string;
    setting?: {
        mode: string;
        mode_label: string;
        requires_location: boolean;
        requires_photo: boolean;
        max_gps_accuracy_m: number;
        max_photo_kb: number;
    };
    shift?: { id: number; name: string; start_time: string; end_time: string; late_tolerance_minutes: number } | null;
    workDate?: string;
    holiday?: string | null;
    leave?: string | null;
    today?: AttendanceRow | null;
    canCheckIn?: boolean;
    canCheckOut?: boolean;
    locations?: Array<{ id: number; name: string; latitude: number; longitude: number; radius_m: number }>;
    history?: Paginated<AttendanceRow>;
    query?: TableQuery;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Absen Saya', href: '/attendance' }];

function distanceMeters(a: { latitude: number; longitude: number }, b: { latitude: number; longitude: number }): number {
    const toRad = (deg: number) => (deg * Math.PI) / 180;
    const dLat = toRad(b.latitude - a.latitude);
    const dLng = toRad(b.longitude - a.longitude);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(a.latitude)) * Math.cos(toRad(b.latitude)) * Math.sin(dLng / 2) ** 2;

    return 6371000 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
}

export default function MyAttendance(props: Props) {
    const { serverTime, employee } = props;
    const now = useServerClock(serverTime);
    const timezone = props.timezone ?? 'Asia/Makassar';

    if (!employee) {
        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <Head title="Absen Saya" />
                <div className="p-4 md:p-6">
                    <EmptyState
                        icon={UserX}
                        title="Akun belum terhubung dengan data pegawai aktif"
                        description="Hubungi administrator kepegawaian agar akun Anda ditautkan ke data pegawai sebelum dapat melakukan absen."
                    />
                </div>
            </AppLayout>
        );
    }

    return <AttendancePanel {...props} now={now} timezone={timezone} />;
}

function AttendancePanel({
    now,
    timezone,
    setting,
    shift,
    workDate,
    holiday,
    leave,
    today,
    canCheckIn,
    canCheckOut,
    locations = [],
    history,
    query,
}: Props & { now: Date; timezone: string }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { state: gps, locate } = useGeolocation();
    const [photo, setPhoto] = useState<File | null>(null);
    const [processing, setProcessing] = useState(false);
    const [cameraKey, setCameraKey] = useState(0);

    const nearest = useMemo(() => {
        if (gps.status !== 'ready' || locations.length === 0) {
            return null;
        }

        return locations.map((location) => ({ location, distance: distanceMeters(gps, location) })).sort((a, b) => a.distance - b.distance)[0];
    }, [gps, locations]);

    const action: 'check-in' | 'check-out' | null = canCheckIn ? 'check-in' : canCheckOut ? 'check-out' : null;
    const locationReady = !setting?.requires_location || gps.status === 'ready';
    const photoReady = !setting?.requires_photo || photo !== null;

    const submit = () => {
        if (!action) {
            return;
        }

        router.post(
            route(`attendance.${action}`),
            {
                latitude: gps.status === 'ready' ? gps.latitude : null,
                longitude: gps.status === 'ready' ? gps.longitude : null,
                accuracy: gps.status === 'ready' ? Math.round(gps.accuracy) : null,
                photo,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setPhoto(null);
                    setCameraKey((key) => key + 1);
                },
            },
        );
    };

    const columns: DataTableColumn<AttendanceRow>[] = [
        { key: 'work_date', header: 'Tanggal', sortable: true, cell: (row) => formatDate(row.work_date) },
        { key: 'shift', header: 'Shift', cell: (row) => row.shift ?? '-' },
        { key: 'check_in_at', header: 'Masuk', cell: (row) => formatTime(row.check_in_at, timezone) },
        { key: 'check_out_at', header: 'Pulang', cell: (row) => formatTime(row.check_out_at, timezone) },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="flex flex-wrap gap-1">
                    <StatusBadge
                        label={row.late_minutes > 0 ? `${row.status_label} ${row.late_minutes} mnt` : row.status_label}
                        tone={row.status === 'late' ? 'warning' : 'success'}
                    />
                    {row.source === 'correction' && <StatusBadge label="Koreksi" tone="info" />}
                </div>
            ),
        },
        {
            key: 'photos',
            header: 'Foto',
            cell: (row) => (
                <div className="flex gap-2">
                    {row.check_in_photo_url && (
                        <a href={row.check_in_photo_url} target="_blank" rel="noopener" className="text-primary text-xs hover:underline">
                            Masuk
                        </a>
                    )}
                    {row.check_out_photo_url && (
                        <a href={row.check_out_photo_url} target="_blank" rel="noopener" className="text-primary text-xs hover:underline">
                            Pulang
                        </a>
                    )}
                    {!row.check_in_photo_url && !row.check_out_photo_url && <span className="text-muted-foreground text-xs">-</span>}
                </div>
            ),
        },
    ];

    const clock = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(now);
    const dateLabel = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: timezone,
    }).format(now);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Absen Saya" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Absen Saya"
                    description={`Mode verifikasi: ${setting?.mode_label}. Waktu absen dicatat dari jam server.`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('attendance.leave-requests.index')}>Ajukan Izin/Cuti</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={route('attendance.corrections.index')}>Ajukan Koreksi</Link>
                            </Button>
                        </>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
                    <section className="grid content-start gap-4 rounded-xl border p-6">
                        <div className="text-center">
                            <p className="text-muted-foreground text-sm capitalize">{dateLabel}</p>
                            <p className="font-mono text-5xl font-bold tracking-tight tabular-nums" aria-live="off">
                                {clock} {timezoneAbbreviation(timezone)}
                            </p>
                            <p className="text-muted-foreground text-xs">Waktu server · {timezoneAbbreviation(timezone)}</p>
                        </div>

                        <dl className="grid grid-cols-2 gap-3 text-sm">
                            <div className="bg-muted/50 rounded-lg p-3">
                                <dt className="text-muted-foreground text-xs">Shift</dt>
                                <dd className="font-medium">
                                    {shift ? `${shift.name} · ${shift.start_time.slice(0, 5)}–${shift.end_time.slice(0, 5)}` : 'Tanpa shift'}
                                </dd>
                            </div>
                            <div className="bg-muted/50 rounded-lg p-3">
                                <dt className="text-muted-foreground text-xs">Tanggal kerja</dt>
                                <dd className="font-medium">{workDate ? formatDate(workDate) : '-'}</dd>
                            </div>
                            <div className="bg-muted/50 rounded-lg p-3">
                                <dt className="text-muted-foreground text-xs">Masuk</dt>
                                <dd className="font-medium">{formatTime(today?.check_in_at ?? null, timezone)}</dd>
                            </div>
                            <div className="bg-muted/50 rounded-lg p-3">
                                <dt className="text-muted-foreground text-xs">Pulang</dt>
                                <dd className="font-medium">{formatTime(today?.check_out_at ?? null, timezone)}</dd>
                            </div>
                        </dl>

                        {today && (
                            <StatusBadge
                                className="justify-self-center"
                                label={today.late_minutes > 0 ? `Terlambat ${today.late_minutes} menit` : today.status_label}
                                tone={today.status === 'late' ? 'warning' : 'success'}
                            />
                        )}
                        {holiday && (
                            <p className="rounded-lg bg-sky-50 p-3 text-center text-sm text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                Hari libur: {holiday}
                            </p>
                        )}
                        {leave && (
                            <p className="rounded-lg bg-amber-50 p-3 text-center text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                Anda tercatat {leave} hari ini.
                            </p>
                        )}
                    </section>

                    <section className="grid content-start gap-4 rounded-xl border p-6">
                        {action === null ? (
                            <EmptyState
                                icon={CalendarClock}
                                title="Absensi hari ini sudah lengkap"
                                description="Sampai jumpa pada hari kerja berikutnya."
                            />
                        ) : (
                            <>
                                <h2 className="font-semibold">{action === 'check-in' ? 'Absen Masuk' : 'Absen Pulang'}</h2>

                                {setting?.requires_location && (
                                    <div className="grid gap-2">
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="flex items-center gap-2 text-sm font-medium">
                                                <MapPin className="size-4" /> Lokasi
                                            </p>
                                            <Button type="button" size="sm" variant="outline" onClick={locate} disabled={gps.status === 'locating'}>
                                                {gps.status === 'locating' && <LoaderCircle className="animate-spin" />}
                                                {gps.status === 'ready' ? 'Perbarui Lokasi' : 'Ambil Lokasi'}
                                            </Button>
                                        </div>
                                        {gps.status === 'idle' && (
                                            <p className="text-muted-foreground text-sm">Tekan "Ambil Lokasi" dan izinkan akses lokasi.</p>
                                        )}
                                        {gps.status === 'locating' && <p className="text-muted-foreground text-sm">Mencari sinyal GPS…</p>}
                                        {gps.status === 'error' && <p className="text-destructive text-sm">{gps.message}</p>}
                                        {gps.status === 'ready' && (
                                            <p
                                                className={cn(
                                                    'rounded-lg p-3 text-sm',
                                                    nearest &&
                                                        nearest.distance <= nearest.location.radius_m &&
                                                        gps.accuracy <= (setting?.max_gps_accuracy_m ?? 100)
                                                        ? 'bg-green-50 text-green-800 dark:bg-green-950 dark:text-green-200'
                                                        : 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
                                                )}
                                            >
                                                Akurasi ±{Math.round(gps.accuracy)} m
                                                {nearest &&
                                                    ` · ±${Math.round(nearest.distance)} m dari ${nearest.location.name} (radius ${nearest.location.radius_m} m)`}
                                            </p>
                                        )}
                                        <InputError message={errors.location} />
                                    </div>
                                )}

                                {setting?.requires_photo && (
                                    <div className="grid gap-2">
                                        <p className="flex items-center gap-2 text-sm font-medium">
                                            <ImageIcon className="size-4" /> Foto wajah
                                        </p>
                                        <CameraCapture key={cameraKey} onCapture={setPhoto} />
                                        <InputError message={errors.photo} />
                                    </div>
                                )}

                                <InputError message={errors.attendance} />

                                <Button size="lg" onClick={submit} disabled={processing || !locationReady || !photoReady}>
                                    {processing ? <LoaderCircle className="animate-spin" /> : action === 'check-in' ? <LogIn /> : <LogOut />}
                                    {action === 'check-in' ? 'Absen Masuk Sekarang' : 'Absen Pulang Sekarang'}
                                </Button>
                                <p className="text-muted-foreground text-xs">
                                    Lokasi dan foto hanya dipakai untuk verifikasi kehadiran dan disimpan secara privat. Jika GPS/kamera bermasalah,
                                    gunakan menu Ajukan Koreksi.
                                </p>
                            </>
                        )}
                    </section>
                </div>

                {history && (
                    <section className="grid gap-3">
                        <h2 className="font-semibold">Riwayat Absensi</h2>
                        <DataTable columns={columns} data={history} query={query} emptyTitle="Belum ada riwayat absensi" />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
