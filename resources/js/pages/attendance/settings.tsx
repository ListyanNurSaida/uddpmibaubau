import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import EmptyState from '@/components/shared/empty-state';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useGeolocation } from '@/hooks/use-geolocation';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Clock, Crosshair, LoaderCircle, MapPin, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useEffect, useState } from 'react';

interface Location {
    id: number;
    name: string;
    address: string | null;
    latitude: number;
    longitude: number;
    radius_m: number;
    is_active: boolean;
    employees_count: number;
}

interface Shift {
    id: number;
    name: string;
    start_time: string;
    end_time: string;
    late_tolerance_minutes: number;
    is_active: boolean;
    crosses_midnight: boolean;
}

interface Props {
    setting: { verification_mode: string; max_gps_accuracy_m: number; working_days: number[]; max_photo_kb: number };
    modes: Array<{ value: string; label: string }>;
    locations: Location[];
    shifts: Shift[];
    holidays: Array<{ id: number; date: string; name: string }>;
    can: { update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Absensi', href: '/attendance/settings' }];
const weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

function Section({ title, description, action, children }: { title: string; description?: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="grid gap-4 rounded-xl border p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {description && <p className="text-muted-foreground text-sm">{description}</p>}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

export default function AttendanceSettings({ setting, modes, locations, shifts, holidays, can }: Props) {
    const [editingLocation, setEditingLocation] = useState<Location | 'new' | null>(null);
    const [editingShift, setEditingShift] = useState<Shift | 'new' | null>(null);
    const [deleting, setDeleting] = useState<{ url: string; label: string } | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Absensi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Absensi"
                    description="Mode verifikasi, lokasi & radius, shift & toleransi keterlambatan, serta hari libur."
                />

                <GeneralSettings setting={setting} modes={modes} editable={can.update} />

                <Section
                    title="Lokasi Kerja"
                    description="Titik koordinat dan radius tempat absen diperbolehkan."
                    action={
                        can.update && (
                            <Button onClick={() => setEditingLocation('new')}>
                                <Plus /> Tambah Lokasi
                            </Button>
                        )
                    }
                >
                    {locations.length === 0 ? (
                        <EmptyState icon={MapPin} title="Belum ada lokasi kerja" description="Mode lokasi membutuhkan minimal satu lokasi aktif." />
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Nama</th>
                                        <th className="px-4 py-3 font-medium">Koordinat</th>
                                        <th className="px-4 py-3 text-right font-medium">Radius</th>
                                        <th className="px-4 py-3 text-right font-medium">Pegawai</th>
                                        <th className="px-4 py-3 font-medium">Status</th>
                                        <th className="px-4 py-3" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {locations.map((location) => (
                                        <tr key={location.id} className="border-t">
                                            <td className="px-4 py-2.5">
                                                <span className="font-medium">{location.name}</span>
                                                {location.address && <span className="text-muted-foreground block text-xs">{location.address}</span>}
                                            </td>
                                            <td className="px-4 py-2.5 font-mono text-xs">
                                                <a
                                                    href={`https://www.google.com/maps/search/?api=1&query=${location.latitude},${location.longitude}`}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className="text-primary hover:underline"
                                                >
                                                    {location.latitude}, {location.longitude}
                                                </a>
                                            </td>
                                            <td className="px-4 py-2.5 text-right">{location.radius_m} m</td>
                                            <td className="px-4 py-2.5 text-right">{location.employees_count}</td>
                                            <td className="px-4 py-2.5">
                                                <StatusBadge
                                                    label={location.is_active ? 'Aktif' : 'Nonaktif'}
                                                    tone={location.is_active ? 'success' : 'neutral'}
                                                />
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                {can.update && (
                                                    <>
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            onClick={() => setEditingLocation(location)}
                                                            aria-label={`Ubah ${location.name}`}
                                                        >
                                                            <Pencil />
                                                        </Button>
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            className="text-destructive"
                                                            onClick={() =>
                                                                setDeleting({
                                                                    url: route('attendance.settings.locations.destroy', location.id),
                                                                    label: location.name,
                                                                })
                                                            }
                                                            aria-label={`Hapus ${location.name}`}
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Section>

                <Section
                    title="Shift & Jam Kerja"
                    description="Keterlambatan dihitung dari jam masuk shift ditambah toleransi. Shift ditetapkan per pegawai di Data Pegawai."
                    action={
                        can.update && (
                            <Button onClick={() => setEditingShift('new')}>
                                <Plus /> Tambah Shift
                            </Button>
                        )
                    }
                >
                    {shifts.length === 0 ? (
                        <EmptyState
                            icon={Clock}
                            title="Belum ada shift"
                            description="Tanpa shift, absensi tetap tercatat tetapi keterlambatan tidak dihitung."
                        />
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {shifts.map((shift) => (
                                <div key={shift.id} className="grid gap-2 rounded-lg border p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="font-medium">{shift.name}</span>
                                        <StatusBadge label={shift.is_active ? 'Aktif' : 'Nonaktif'} tone={shift.is_active ? 'success' : 'neutral'} />
                                    </div>
                                    <p className="font-mono text-2xl tabular-nums">
                                        {shift.start_time}–{shift.end_time}
                                    </p>
                                    <p className="text-muted-foreground text-xs">
                                        Toleransi {shift.late_tolerance_minutes} menit{shift.crosses_midnight && ' · melewati tengah malam'}
                                    </p>
                                    {can.update && (
                                        <div className="flex gap-1">
                                            <Button size="sm" variant="outline" onClick={() => setEditingShift(shift)}>
                                                <Pencil /> Ubah
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="text-destructive"
                                                onClick={() =>
                                                    setDeleting({ url: route('attendance.settings.shifts.destroy', shift.id), label: shift.name })
                                                }
                                            >
                                                <Trash2 /> Hapus
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </Section>

                <HolidaySection
                    holidays={holidays}
                    editable={can.update}
                    onDelete={(holiday) => setDeleting({ url: route('attendance.settings.holidays.destroy', holiday.id), label: holiday.name })}
                />
            </div>

            {editingLocation !== null && (
                <LocationDialog location={editingLocation === 'new' ? null : editingLocation} onClose={() => setEditingLocation(null)} />
            )}
            {editingShift !== null && <ShiftDialog shift={editingShift === 'new' ? null : editingShift} onClose={() => setEditingShift(null)} />}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus "${deleting?.label}"?`}
                description="Data yang masih dipakai pegawai tidak dapat dihapus; nonaktifkan saja."
                confirmLabel="Hapus"
                destructive
                onConfirm={() => deleting && router.delete(deleting.url, { preserveScroll: true, onFinish: () => setDeleting(null) })}
            />
        </AppLayout>
    );
}

function GeneralSettings({ setting, modes, editable }: { setting: Props['setting']; modes: Props['modes']; editable: boolean }) {
    const { data, setData, put, processing, errors, isDirty } = useForm(setting);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('attendance.settings.update'), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <Section
                title="Mode & Aturan Umum"
                action={
                    editable && (
                        <Button type="submit" disabled={processing || !isDirty}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan
                        </Button>
                    )
                }
            >
                <div className="grid gap-6 md:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="verification_mode">Mode verifikasi</Label>
                        <NativeSelect
                            id="verification_mode"
                            value={data.verification_mode}
                            onChange={(e) => setData('verification_mode', e.target.value)}
                            disabled={!editable}
                        >
                            {modes.map((mode) => (
                                <option key={mode.value} value={mode.value}>
                                    {mode.label}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.verification_mode} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="max_gps_accuracy_m">Batas akurasi GPS (meter)</Label>
                        <Input
                            id="max_gps_accuracy_m"
                            type="number"
                            min={5}
                            max={1000}
                            value={data.max_gps_accuracy_m}
                            onChange={(e) => setData('max_gps_accuracy_m', Number(e.target.value))}
                            disabled={!editable}
                        />
                        <p className="text-muted-foreground text-xs">Posisi dengan akurasi lebih buruk dari batas ini ditolak.</p>
                        <InputError message={errors.max_gps_accuracy_m} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="max_photo_kb">Ukuran foto maksimal (KB)</Label>
                        <Input
                            id="max_photo_kb"
                            type="number"
                            min={100}
                            max={10240}
                            value={data.max_photo_kb}
                            onChange={(e) => setData('max_photo_kb', Number(e.target.value))}
                            disabled={!editable}
                        />
                        <InputError message={errors.max_photo_kb} />
                    </div>
                </div>
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">Hari kerja</legend>
                    <div className="flex flex-wrap gap-3">
                        {weekdays.map((label, index) => {
                            const day = index + 1;

                            return (
                                <label key={day} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm">
                                    <Checkbox
                                        checked={data.working_days.includes(day)}
                                        disabled={!editable}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'working_days',
                                                checked === true
                                                    ? [...data.working_days, day].sort()
                                                    : data.working_days.filter((value) => value !== day),
                                            )
                                        }
                                    />
                                    {label}
                                </label>
                            );
                        })}
                    </div>
                    <InputError message={errors.working_days} />
                </fieldset>
            </Section>
        </form>
    );
}

function LocationDialog({ location, onClose }: { location: Location | null; onClose: () => void }) {
    const { state: gps, locate } = useGeolocation();
    const { data, setData, post, put, processing, errors } = useForm({
        name: location?.name ?? '',
        address: location?.address ?? '',
        latitude: location ? String(location.latitude) : '',
        longitude: location ? String(location.longitude) : '',
        radius_m: location?.radius_m ?? 100,
        is_active: location?.is_active ?? true,
    });

    useEffect(() => {
        if (gps.status === 'ready') {
            setData((current) => ({ ...current, latitude: gps.latitude.toFixed(7), longitude: gps.longitude.toFixed(7) }));
        }
    }, [gps, setData]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (location) {
            put(route('attendance.settings.locations.update', location.id), options);
        } else {
            post(route('attendance.settings.locations.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{location ? 'Ubah Lokasi Kerja' : 'Tambah Lokasi Kerja'}</DialogTitle>
                        <DialogDescription>Ambil koordinat saat berada tepat di lokasi, atau salin dari Google Maps.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="location-name">Nama lokasi</Label>
                        <Input id="location-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="location-address">Alamat (opsional)</Label>
                        <Input id="location-address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="location-lat">Lintang (latitude)</Label>
                            <Input
                                id="location-lat"
                                inputMode="decimal"
                                value={data.latitude}
                                onChange={(e) => setData('latitude', e.target.value)}
                                placeholder="-5.47…"
                            />
                            <InputError message={errors.latitude} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="location-lng">Bujur (longitude)</Label>
                            <Input
                                id="location-lng"
                                inputMode="decimal"
                                value={data.longitude}
                                onChange={(e) => setData('longitude', e.target.value)}
                                placeholder="122.6…"
                            />
                            <InputError message={errors.longitude} />
                        </div>
                    </div>
                    <Button type="button" variant="outline" onClick={locate} disabled={gps.status === 'locating'}>
                        {gps.status === 'locating' ? <LoaderCircle className="animate-spin" /> : <Crosshair />}
                        Gunakan lokasi saya saat ini
                    </Button>
                    {gps.status === 'ready' && <p className="text-muted-foreground text-xs">Akurasi perangkat ±{Math.round(gps.accuracy)} m.</p>}
                    {gps.status === 'error' && <p className="text-destructive text-xs">{gps.message}</p>}
                    <div className="grid gap-2">
                        <Label htmlFor="location-radius">Radius (meter)</Label>
                        <Input
                            id="location-radius"
                            type="number"
                            min={10}
                            max={5000}
                            value={data.radius_m}
                            onChange={(e) => setData('radius_m', Number(e.target.value))}
                        />
                        <InputError message={errors.radius_m} />
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                        Aktif
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ShiftDialog({ shift, onClose }: { shift: Shift | null; onClose: () => void }) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: shift?.name ?? '',
        start_time: shift?.start_time ?? '08:00',
        end_time: shift?.end_time ?? '16:00',
        late_tolerance_minutes: shift?.late_tolerance_minutes ?? 15,
        is_active: shift?.is_active ?? true,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (shift) {
            put(route('attendance.settings.shifts.update', shift.id), options);
        } else {
            post(route('attendance.settings.shifts.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{shift ? 'Ubah Shift' : 'Tambah Shift'}</DialogTitle>
                        <DialogDescription>Jam pulang lebih awal dari jam masuk berarti shift melewati tengah malam.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="shift-name">Nama shift</Label>
                        <Input id="shift-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid grid-cols-3 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="shift-start">Jam masuk</Label>
                            <Input id="shift-start" type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} />
                            <InputError message={errors.start_time} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="shift-end">Jam pulang</Label>
                            <Input id="shift-end" type="time" value={data.end_time} onChange={(e) => setData('end_time', e.target.value)} />
                            <InputError message={errors.end_time} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="shift-tolerance">Toleransi (mnt)</Label>
                            <Input
                                id="shift-tolerance"
                                type="number"
                                min={0}
                                max={240}
                                value={data.late_tolerance_minutes}
                                onChange={(e) => setData('late_tolerance_minutes', Number(e.target.value))}
                            />
                            <InputError message={errors.late_tolerance_minutes} />
                        </div>
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                        Aktif
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function HolidaySection({
    holidays,
    editable,
    onDelete,
}: {
    holidays: Props['holidays'];
    editable: boolean;
    onDelete: (holiday: Props['holidays'][number]) => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({ date: '', name: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('attendance.settings.holidays.store'), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <Section title="Hari Libur" description="Hari libur nasional/cuti bersama tidak dihitung sebagai hari kerja di rekap.">
            {editable && (
                <form onSubmit={submit} className="flex flex-col gap-3 md:flex-row md:items-end">
                    <div className="grid gap-1.5">
                        <Label htmlFor="holiday-date">Tanggal</Label>
                        <Input id="holiday-date" type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} required />
                        <InputError message={errors.date} />
                    </div>
                    <div className="grid flex-1 gap-1.5">
                        <Label htmlFor="holiday-name">Keterangan</Label>
                        <Input
                            id="holiday-name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Contoh: Hari Raya Idulfitri"
                            required
                        />
                        <InputError message={errors.name} />
                    </div>
                    <Button type="submit" disabled={processing}>
                        <Plus /> Tambah
                    </Button>
                </form>
            )}
            {holidays.length === 0 ? (
                <p className="text-muted-foreground text-sm">Belum ada hari libur tahun ini.</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {holidays.map((holiday) => (
                        <li key={holiday.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                            <span>
                                <span className="font-medium">{formatDate(holiday.date)}</span> — {holiday.name}
                            </span>
                            {editable && (
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() => onDelete(holiday)}
                                    aria-label={`Hapus ${holiday.name}`}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}
