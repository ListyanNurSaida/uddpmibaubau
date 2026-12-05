import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Option } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';

interface EmployeeFormData {
    employee_number: string;
    name: string;
    gender: string;
    birth_place: string;
    birth_date: string;
    phone: string;
    email: string;
    address: string;
    work_unit_id: string;
    position_id: string;
    employment_status_id: string;
    supervisor_id: string;
    work_location_id: string;
    work_shift_id: string;
    joined_at: string;
    is_active: boolean;
    [key: string]: string | boolean;
}

interface Props {
    employee: (Partial<Record<keyof EmployeeFormData, string | number | boolean | null>> & { id: number }) | null;
    options: {
        work_units: Option[];
        positions: Option[];
        employment_statuses: Option[];
        supervisors: Array<{ id: number; name: string; employee_number: string }>;
        work_locations: Option[];
        work_shifts: Option[];
    };
}

function Field({
    label,
    htmlFor,
    error,
    required,
    hint,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    required?: boolean;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={htmlFor}>
                {label}
                {required && <span className="text-destructive"> *</span>}
            </Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export default function EmployeeForm({ employee, options }: Props) {
    const isEditing = employee !== null;
    const value = (key: keyof EmployeeFormData) => (employee?.[key] === null || employee?.[key] === undefined ? '' : String(employee[key]));

    const { data, setData, post, put, processing, errors, transform } = useForm<EmployeeFormData>({
        employee_number: value('employee_number'),
        name: value('name'),
        gender: value('gender'),
        birth_place: value('birth_place'),
        birth_date: value('birth_date'),
        phone: value('phone'),
        email: value('email'),
        address: value('address'),
        work_unit_id: value('work_unit_id'),
        position_id: value('position_id'),
        employment_status_id: value('employment_status_id'),
        supervisor_id: value('supervisor_id'),
        work_location_id: value('work_location_id'),
        work_shift_id: value('work_shift_id'),
        joined_at: value('joined_at'),
        is_active: employee ? Boolean(employee.is_active) : true,
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pegawai', href: '/employees' },
        { title: isEditing ? 'Ubah' : 'Tambah', href: '#' },
    ];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        transform((formData) => {
            const payload: Record<string, string | boolean | null> = {};
            Object.entries(formData).forEach(([key, fieldValue]) => {
                payload[key] = fieldValue === '' ? null : fieldValue;
            });

            if (isEditing) {
                delete payload.work_unit_id;
                delete payload.position_id;
            }

            return payload;
        });

        if (isEditing) {
            put(route('employees.update', employee.id));
        } else {
            post(route('employees.store'));
        }
    };

    const activeOptions = (items: Option[], currentId: string) => items.filter((item) => item.is_active !== false || String(item.id) === currentId);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEditing ? 'Ubah Pegawai' : 'Tambah Pegawai'} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6" noValidate>
                <PageHeader
                    title={isEditing ? 'Ubah Data Pegawai' : 'Tambah Pegawai'}
                    description="Kolom bertanda * wajib diisi. Unit kerja dan jabatan diubah melalui menu Mutasi di profil pegawai."
                />

                <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                    <h2 className="font-semibold md:col-span-2">Identitas</h2>
                    <Field label="Nomor Pegawai" htmlFor="employee_number" error={errors.employee_number} required>
                        <Input
                            id="employee_number"
                            value={data.employee_number}
                            onChange={(e) => setData('employee_number', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Nama Lengkap" htmlFor="name" error={errors.name} required>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="off" />
                    </Field>
                    <Field label="Jenis Kelamin" htmlFor="gender" error={errors.gender}>
                        <NativeSelect id="gender" value={data.gender} onChange={(e) => setData('gender', e.target.value)}>
                            <option value="">Pilih…</option>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </NativeSelect>
                    </Field>
                    <div className="grid grid-cols-2 gap-4">
                        <Field label="Tempat Lahir" htmlFor="birth_place" error={errors.birth_place}>
                            <Input id="birth_place" value={data.birth_place} onChange={(e) => setData('birth_place', e.target.value)} />
                        </Field>
                        <Field label="Tanggal Lahir" htmlFor="birth_date" error={errors.birth_date}>
                            <Input id="birth_date" type="date" value={data.birth_date} onChange={(e) => setData('birth_date', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Nomor Telepon" htmlFor="phone" error={errors.phone}>
                        <Input id="phone" type="tel" inputMode="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                    </Field>
                    <Field label="Email" htmlFor="email" error={errors.email}>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                    </Field>
                    <div className="md:col-span-2">
                        <Field label="Alamat" htmlFor="address" error={errors.address}>
                            <Textarea id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} rows={3} />
                        </Field>
                    </div>
                </section>

                <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                    <h2 className="font-semibold md:col-span-2">Kepegawaian</h2>
                    <Field
                        label="Unit Kerja"
                        htmlFor="work_unit_id"
                        error={errors.work_unit_id}
                        required={!isEditing}
                        hint={isEditing ? 'Ubah melalui menu Mutasi.' : undefined}
                    >
                        <NativeSelect
                            id="work_unit_id"
                            value={data.work_unit_id}
                            onChange={(e) => setData('work_unit_id', e.target.value)}
                            disabled={isEditing}
                        >
                            <option value="">Pilih unit kerja…</option>
                            {activeOptions(options.work_units, data.work_unit_id).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Jabatan"
                        htmlFor="position_id"
                        error={errors.position_id}
                        required={!isEditing}
                        hint={isEditing ? 'Ubah melalui menu Mutasi.' : undefined}
                    >
                        <NativeSelect
                            id="position_id"
                            value={data.position_id}
                            onChange={(e) => setData('position_id', e.target.value)}
                            disabled={isEditing}
                        >
                            <option value="">Pilih jabatan…</option>
                            {activeOptions(options.positions, data.position_id).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Status Pegawai" htmlFor="employment_status_id" error={errors.employment_status_id} required>
                        <NativeSelect
                            id="employment_status_id"
                            value={data.employment_status_id}
                            onChange={(e) => setData('employment_status_id', e.target.value)}
                        >
                            <option value="">Pilih status…</option>
                            {activeOptions(options.employment_statuses, data.employment_status_id).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Atasan Langsung" htmlFor="supervisor_id" error={errors.supervisor_id}>
                        <NativeSelect id="supervisor_id" value={data.supervisor_id} onChange={(e) => setData('supervisor_id', e.target.value)}>
                            <option value="">Tidak ada</option>
                            {options.supervisors
                                .filter((item) => item.id !== employee?.id)
                                .map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.employee_number})
                                    </option>
                                ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Tanggal Bergabung" htmlFor="joined_at" error={errors.joined_at}>
                        <Input id="joined_at" type="date" value={data.joined_at} onChange={(e) => setData('joined_at', e.target.value)} />
                    </Field>
                    <label className="flex items-center gap-3 self-end pb-2">
                        <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                        <span className="text-sm">Pegawai aktif</span>
                    </label>
                </section>

                <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                    <div className="md:col-span-2">
                        <h2 className="font-semibold">Absensi</h2>
                        <p className="text-muted-foreground text-sm">Kosongkan lokasi agar pegawai dapat absen di lokasi kerja aktif mana pun.</p>
                    </div>
                    <Field label="Lokasi Absen" htmlFor="work_location_id" error={errors.work_location_id}>
                        <NativeSelect
                            id="work_location_id"
                            value={data.work_location_id}
                            onChange={(e) => setData('work_location_id', e.target.value)}
                        >
                            <option value="">Semua lokasi kerja aktif</option>
                            {activeOptions(options.work_locations, data.work_location_id).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Shift" htmlFor="work_shift_id" error={errors.work_shift_id} hint="Tanpa shift, keterlambatan tidak dihitung.">
                        <NativeSelect id="work_shift_id" value={data.work_shift_id} onChange={(e) => setData('work_shift_id', e.target.value)}>
                            <option value="">Tanpa shift</option>
                            {activeOptions(options.work_shifts, data.work_shift_id).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </section>

                <div className="flex justify-end gap-2">
                    <Button variant="outline" asChild>
                        <Link href={isEditing ? route('employees.show', employee.id) : route('employees.index')}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
