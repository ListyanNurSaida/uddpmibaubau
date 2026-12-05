import PermissionMatrix, { type PermissionMatrixGroup } from '@/components/access/permission-matrix';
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
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Option } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { History, KeyRound, LoaderCircle, LogOut, Pencil, Power, Shuffle, Trash2, UserPlus } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

interface Employee {
    id: number;
    employee_number: string;
    name: string;
    gender: 'L' | 'P' | null;
    birth_place: string | null;
    birth_date: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    is_active: boolean;
    joined_at: string | null;
    work_unit: string | null;
    work_unit_id: number;
    position: string | null;
    position_id: number;
    employment_status: string | null;
    supervisor: { id: number; name: string; employee_number: string } | null;
    work_location: string | null;
    work_shift: string | null;
}

interface Account {
    id: number;
    email: string;
    is_active: boolean;
    deactivated_at: string | null;
    deactivation_reason: string | null;
    last_login_at: string | null;
    is_super_admin: boolean;
    roles: Array<{ id: number; name: string }>;
    permissions: string[];
    effective_permissions: string[];
}

interface Mutation {
    id: number;
    effective_date: string;
    from_work_unit: string | null;
    to_work_unit: string | null;
    from_position: string | null;
    to_position: string | null;
    decree_number: string | null;
    reason: string;
    created_by: string | null;
}

interface Props {
    employee: Employee;
    account: Account | null;
    mutations: Mutation[] | null;
    activities: Array<{ id: number; event: string; ip_address: string | null; created_at: string }> | null;
    options: { work_units: Option[]; positions: Option[] };
    accessOptions: { roles: Array<Option & { is_super_admin: boolean }>; matrix: PermissionMatrixGroup[]; actions: Record<string, string> } | null;
    can: { update: boolean; delete: boolean; createMutation: boolean; createAccount: boolean; updateAccess: boolean; manageAccount: boolean };
}

type Tab = 'profile' | 'account' | 'mutations' | 'activities';

const eventLabels: Record<string, string> = {
    'auth.login': 'Masuk ke sistem',
    'auth.logout': 'Keluar dari sistem',
    'auth.login_failed': 'Gagal masuk',
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-1">
            <dt className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</dt>
            <dd className="text-sm">{children || '-'}</dd>
        </div>
    );
}

export default function EmployeeShow({ employee, account, mutations, activities, options, accessOptions, can }: Props) {
    const [tab, setTab] = useState<Tab>('profile');
    const [dialog, setDialog] = useState<null | 'mutation' | 'account' | 'deactivate' | 'force-logout' | 'delete'>(null);
    const [processing, setProcessing] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Pegawai', href: '/employees' },
        { title: employee.name, href: `/employees/${employee.id}` },
    ];

    const tabs: Array<{ key: Tab; label: string; visible: boolean }> = [
        { key: 'profile', label: 'Profil', visible: true },
        { key: 'account', label: 'Akun & Hak Akses', visible: account !== null || can.createAccount },
        { key: 'mutations', label: 'Riwayat Mutasi', visible: mutations !== null },
        { key: 'activities', label: 'Aktivitas', visible: activities !== null },
    ];

    const postAction = (routeName: string, data: Record<string, string> = {}) => {
        router.post(route(routeName, employee.id), data, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setDialog(null),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={employee.name} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={employee.name}
                    description={`${employee.employee_number} · ${employee.position ?? '-'} · ${employee.work_unit ?? '-'}`}
                    actions={
                        <>
                            <StatusBadge
                                label={employee.is_active ? 'Pegawai aktif' : 'Pegawai nonaktif'}
                                tone={employee.is_active ? 'success' : 'neutral'}
                            />
                            {can.createMutation && (
                                <Button variant="outline" onClick={() => setDialog('mutation')}>
                                    <Shuffle />
                                    Mutasi
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={route('employees.edit', employee.id)}>
                                        <Pencil />
                                        Ubah
                                    </Link>
                                </Button>
                            )}
                            {can.delete && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setDialog('delete')}>
                                    <Trash2 />
                                    Hapus
                                </Button>
                            )}
                        </>
                    }
                />

                <div role="tablist" aria-label="Detail pegawai" className="flex gap-1 overflow-x-auto border-b">
                    {tabs
                        .filter((item) => item.visible)
                        .map((item) => (
                            <button
                                key={item.key}
                                role="tab"
                                type="button"
                                aria-selected={tab === item.key}
                                onClick={() => setTab(item.key)}
                                className={cn(
                                    '-mb-px border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors',
                                    tab === item.key
                                        ? 'border-primary text-primary'
                                        : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                {item.label}
                            </button>
                        ))}
                </div>

                {tab === 'profile' && (
                    <dl className="grid gap-6 rounded-xl border p-6 sm:grid-cols-2 lg:grid-cols-3">
                        <Detail label="Nomor Pegawai">{employee.employee_number}</Detail>
                        <Detail label="Jenis Kelamin">{employee.gender === 'L' ? 'Laki-laki' : employee.gender === 'P' ? 'Perempuan' : null}</Detail>
                        <Detail label="Tempat, Tanggal Lahir">
                            {[employee.birth_place, employee.birth_date ? formatDate(employee.birth_date) : null].filter(Boolean).join(', ')}
                        </Detail>
                        <Detail label="Telepon">{employee.phone}</Detail>
                        <Detail label="Email">{employee.email}</Detail>
                        <Detail label="Tanggal Bergabung">{employee.joined_at ? formatDate(employee.joined_at) : null}</Detail>
                        <Detail label="Unit Kerja">{employee.work_unit}</Detail>
                        <Detail label="Jabatan">{employee.position}</Detail>
                        <Detail label="Status Pegawai">{employee.employment_status}</Detail>
                        <Detail label="Atasan">
                            {employee.supervisor && (
                                <Link href={route('employees.show', employee.supervisor.id)} className="text-primary hover:underline">
                                    {employee.supervisor.name}
                                </Link>
                            )}
                        </Detail>
                        <Detail label="Lokasi Absen">{employee.work_location ?? 'Semua lokasi aktif'}</Detail>
                        <Detail label="Shift">{employee.work_shift}</Detail>
                        <div className="sm:col-span-2">
                            <Detail label="Alamat">{employee.address}</Detail>
                        </div>
                    </dl>
                )}

                {tab === 'account' && (
                    <AccountSection
                        employeeId={employee.id}
                        employeeEmail={employee.email}
                        account={account}
                        accessOptions={accessOptions}
                        can={can}
                        onCreate={() => setDialog('account')}
                        onDeactivate={() => setDialog('deactivate')}
                        onActivate={() => postAction('employees.account.activate')}
                        onForceLogout={() => setDialog('force-logout')}
                        processing={processing}
                    />
                )}

                {tab === 'mutations' && mutations && (
                    <div className="overflow-x-auto rounded-xl border">
                        {mutations.length === 0 ? (
                            <EmptyState
                                icon={History}
                                title="Belum ada riwayat mutasi"
                                description="Mutasi unit kerja atau jabatan akan tercatat di sini."
                                className="m-4"
                            />
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Tanggal Efektif</th>
                                        <th className="px-4 py-3 font-medium">Unit Kerja</th>
                                        <th className="px-4 py-3 font-medium">Jabatan</th>
                                        <th className="px-4 py-3 font-medium">No. SK</th>
                                        <th className="px-4 py-3 font-medium">Alasan</th>
                                        <th className="px-4 py-3 font-medium">Dicatat oleh</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {mutations.map((mutation) => (
                                        <tr key={mutation.id} className="border-t align-top">
                                            <td className="px-4 py-3 whitespace-nowrap">{formatDate(mutation.effective_date)}</td>
                                            <td className="px-4 py-3">
                                                {mutation.from_work_unit} → <strong>{mutation.to_work_unit}</strong>
                                            </td>
                                            <td className="px-4 py-3">
                                                {mutation.from_position} → <strong>{mutation.to_position}</strong>
                                            </td>
                                            <td className="px-4 py-3">{mutation.decree_number ?? '-'}</td>
                                            <td className="px-4 py-3">{mutation.reason}</td>
                                            <td className="px-4 py-3">{mutation.created_by ?? '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                )}

                {tab === 'activities' && activities && (
                    <div className="rounded-xl border">
                        {activities.length === 0 ? (
                            <EmptyState icon={History} title="Belum ada aktivitas" className="m-4" />
                        ) : (
                            <ul className="divide-y">
                                {activities.map((activity) => (
                                    <li
                                        key={activity.id}
                                        className="flex flex-col gap-1 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <span>{eventLabels[activity.event] ?? activity.event}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {formatDateTime(activity.created_at)} {activity.ip_address && `· ${activity.ip_address}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>

            <MutationDialog open={dialog === 'mutation'} onClose={() => setDialog(null)} employee={employee} options={options} />

            <CreateAccountDialog
                open={dialog === 'account'}
                onClose={() => setDialog(null)}
                employeeId={employee.id}
                defaultEmail={employee.email ?? ''}
                roles={accessOptions?.roles ?? []}
            />

            <ConfirmDialog
                open={dialog === 'deactivate'}
                onOpenChange={(open) => setDialog(open ? 'deactivate' : null)}
                title="Nonaktifkan akun login?"
                description="Pengguna tidak dapat login dan seluruh sesi aktifnya akan diakhiri. Data dan riwayat tetap tersimpan."
                confirmLabel="Nonaktifkan"
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) => postAction('employees.account.deactivate', { reason: reason ?? '' })}
            />

            <ConfirmDialog
                open={dialog === 'force-logout'}
                onOpenChange={(open) => setDialog(open ? 'force-logout' : null)}
                title="Paksa keluar dari semua perangkat?"
                description="Semua sesi login pengguna ini akan diakhiri. Pengguna dapat login kembali."
                confirmLabel="Paksa keluar"
                destructive
                processing={processing}
                onConfirm={() => postAction('employees.account.force-logout')}
            />

            <ConfirmDialog
                open={dialog === 'delete'}
                onOpenChange={(open) => setDialog(open ? 'delete' : null)}
                title="Hapus data pegawai?"
                description="Data akan diarsipkan (soft delete) dan tidak tampil di daftar. Akun login harus dinonaktifkan terlebih dahulu."
                confirmLabel="Hapus"
                destructive
                processing={processing}
                onConfirm={() =>
                    router.delete(route('employees.destroy', employee.id), {
                        onStart: () => setProcessing(true),
                        onFinish: () => {
                            setProcessing(false);
                            setDialog(null);
                        },
                    })
                }
            />
        </AppLayout>
    );
}

function AccountSection({
    employeeId,
    employeeEmail,
    account,
    accessOptions,
    can,
    onCreate,
    onDeactivate,
    onActivate,
    onForceLogout,
    processing,
}: {
    employeeId: number;
    employeeEmail: string | null;
    account: Account | null;
    accessOptions: Props['accessOptions'];
    can: Props['can'];
    onCreate: () => void;
    onDeactivate: () => void;
    onActivate: () => void;
    onForceLogout: () => void;
    processing: boolean;
}) {
    if (!account) {
        return (
            <EmptyState
                icon={UserPlus}
                title="Pegawai belum memiliki akun login"
                description={
                    employeeEmail
                        ? `Buat akun agar pegawai dapat masuk ke sistem (email pegawai: ${employeeEmail}).`
                        : 'Buat akun agar pegawai dapat masuk ke sistem.'
                }
                action={
                    can.createAccount && (
                        <Button onClick={onCreate}>
                            <UserPlus />
                            Buat Akun
                        </Button>
                    )
                }
            />
        );
    }

    return (
        <div className="grid gap-6">
            <div className="grid gap-4 rounded-xl border p-6 md:grid-cols-[1fr_auto]">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Email Login">{account.email}</Detail>
                    <Detail label="Status Akun">
                        <StatusBadge label={account.is_active ? 'Aktif' : 'Dinonaktifkan'} tone={account.is_active ? 'success' : 'danger'} />
                    </Detail>
                    <Detail label="Login Terakhir">{account.last_login_at ? formatDateTime(account.last_login_at) : 'Belum pernah'}</Detail>
                    {!account.is_active && (
                        <div className="sm:col-span-3">
                            <Detail label="Alasan Penonaktifan">
                                {account.deactivation_reason} {account.deactivated_at && `(${formatDateTime(account.deactivated_at)})`}
                            </Detail>
                        </div>
                    )}
                </dl>
                {can.manageAccount && (
                    <div className="flex flex-wrap items-start gap-2">
                        {account.is_active ? (
                            <>
                                <Button variant="outline" onClick={onForceLogout} disabled={processing}>
                                    <LogOut />
                                    Paksa Keluar
                                </Button>
                                <Button variant="destructive" onClick={onDeactivate} disabled={processing}>
                                    <Power />
                                    Nonaktifkan
                                </Button>
                            </>
                        ) : (
                            <Button onClick={onActivate} disabled={processing}>
                                <Power />
                                Aktifkan Kembali
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {accessOptions && <AccessEditor employeeId={employeeId} account={account} accessOptions={accessOptions} editable={can.updateAccess} />}
        </div>
    );
}

function AccessEditor({
    employeeId,
    account,
    accessOptions,
    editable,
}: {
    employeeId: number;
    account: Account;
    accessOptions: NonNullable<Props['accessOptions']>;
    editable: boolean;
}) {
    const { data, setData, put, processing, errors, isDirty } = useForm({
        roles: account.roles.map((role) => role.id),
        permissions: account.permissions,
    });

    const inherited = account.effective_permissions.filter((permission) => !account.permissions.includes(permission));

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('employees.account.access', employeeId), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-6 rounded-xl border p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="flex items-center gap-2 font-semibold">
                        <KeyRound className="size-4" />
                        Hak Akses
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        Role menentukan hak akses utama. Permission tambahan hanya untuk kebutuhan khusus.
                    </p>
                </div>
                {editable && (
                    <Button type="submit" disabled={processing || !isDirty}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Hak Akses
                    </Button>
                )}
            </div>

            <fieldset className="grid gap-3">
                <legend className="mb-2 text-sm font-medium">Role</legend>
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    {accessOptions.roles.map((role) => (
                        <label key={role.id} className="hover:bg-muted/40 flex items-center gap-3 rounded-lg border px-3 py-2 text-sm">
                            <Checkbox
                                checked={data.roles.includes(role.id)}
                                disabled={!editable}
                                onCheckedChange={(checked) =>
                                    setData('roles', checked === true ? [...data.roles, role.id] : data.roles.filter((id) => id !== role.id))
                                }
                            />
                            <span>{role.name}</span>
                            {role.is_super_admin && <StatusBadge label="Akses penuh" tone="danger" className="ml-auto" />}
                        </label>
                    ))}
                </div>
                <InputError message={errors.roles} />
            </fieldset>

            {account.is_super_admin ? (
                <p className="bg-muted rounded-lg p-4 text-sm">Pengguna ini Super Administrator dan memiliki seluruh hak akses.</p>
            ) : (
                <div className="grid gap-2">
                    <p className="text-sm font-medium">Permission tambahan</p>
                    <p className="text-muted-foreground text-xs">Kotak redup = sudah didapat dari role yang tersimpan.</p>
                    <PermissionMatrix
                        matrix={accessOptions.matrix}
                        actions={accessOptions.actions}
                        value={data.permissions}
                        inherited={inherited}
                        onChange={(value) => setData('permissions', value)}
                        disabled={!editable}
                    />
                    <InputError message={errors.permissions} />
                </div>
            )}
        </form>
    );
}

function MutationDialog({ open, onClose, employee, options }: { open: boolean; onClose: () => void; employee: Employee; options: Props['options'] }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        work_unit_id: String(employee.work_unit_id),
        position_id: String(employee.position_id),
        effective_date: new Date().toISOString().slice(0, 10),
        decree_number: '',
        reason: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('employees.mutations.store', employee.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Catat Mutasi</DialogTitle>
                        <DialogDescription>
                            Saat ini: {employee.position} · {employee.work_unit}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="mutation-unit">Unit kerja baru</Label>
                        <NativeSelect id="mutation-unit" value={data.work_unit_id} onChange={(e) => setData('work_unit_id', e.target.value)}>
                            {options.work_units
                                .filter((item) => item.is_active !== false)
                                .map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                        </NativeSelect>
                        <InputError message={errors.work_unit_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="mutation-position">Jabatan baru</Label>
                        <NativeSelect id="mutation-position" value={data.position_id} onChange={(e) => setData('position_id', e.target.value)}>
                            {options.positions
                                .filter((item) => item.is_active !== false)
                                .map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                        </NativeSelect>
                        <InputError message={errors.position_id} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="mutation-date">Tanggal efektif</Label>
                            <Input
                                id="mutation-date"
                                type="date"
                                value={data.effective_date}
                                onChange={(e) => setData('effective_date', e.target.value)}
                            />
                            <InputError message={errors.effective_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="mutation-decree">No. SK (opsional)</Label>
                            <Input id="mutation-decree" value={data.decree_number} onChange={(e) => setData('decree_number', e.target.value)} />
                            <InputError message={errors.decree_number} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="mutation-reason">Alasan</Label>
                        <Input id="mutation-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} required />
                        <InputError message={errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan Mutasi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CreateAccountDialog({
    open,
    onClose,
    employeeId,
    defaultEmail,
    roles,
}: {
    open: boolean;
    onClose: () => void;
    employeeId: number;
    defaultEmail: string;
    roles: Array<Option & { is_super_admin: boolean }>;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: defaultEmail,
        password: '',
        password_confirmation: '',
        roles: [] as number[],
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('employees.account.store', employeeId), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Buat Akun Login</DialogTitle>
                        <DialogDescription>Sampaikan kata sandi awal secara langsung kepada pegawai dan minta segera menggantinya.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="account-email">Email login</Label>
                        <Input
                            id="account-email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                            autoComplete="off"
                        />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="account-password">Kata sandi awal</Label>
                            <Input
                                id="account-password"
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                required
                                autoComplete="new-password"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="account-password-confirmation">Ulangi kata sandi</Label>
                            <Input
                                id="account-password-confirmation"
                                type="password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                required
                                autoComplete="new-password"
                            />
                        </div>
                    </div>
                    <p className="text-muted-foreground -mt-2 text-xs">Minimal 10 karakter, mengandung huruf dan angka.</p>
                    <InputError message={errors.password} />
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Role awal</legend>
                        {roles.map((role) => (
                            <label key={role.id} className="flex items-center gap-3 text-sm">
                                <Checkbox
                                    checked={data.roles.includes(role.id)}
                                    onCheckedChange={(checked) =>
                                        setData('roles', checked === true ? [...data.roles, role.id] : data.roles.filter((id) => id !== role.id))
                                    }
                                />
                                {role.name}
                            </label>
                        ))}
                        <InputError message={errors.roles} />
                    </fieldset>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Buat Akun
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
