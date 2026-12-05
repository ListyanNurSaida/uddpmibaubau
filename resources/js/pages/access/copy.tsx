import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Eye, LoaderCircle, Search } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

interface UserOption {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    employee_number: string | null;
}

interface PreviewRow {
    user_id: number;
    name: string;
    email: string;
    before: { roles: string[]; permissions: string[] };
    after: { roles: string[]; permissions: string[] };
    added: string[];
    removed: string[];
}

interface CopyForm {
    source_type: 'user' | 'role';
    source_id: string;
    target_ids: number[];
    mode: 'replace' | 'merge';
    reason: string;
    [key: string]: string | number[];
}

interface Props {
    users: UserOption[];
    roles: Array<{ id: number; name: string; is_super_admin: boolean }>;
    preview: PreviewRow[] | null;
    input: Partial<CopyForm> | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Salin Hak Akses', href: '/access/copy' }];

const modes = [
    { value: 'merge', title: 'Gabungkan (merge)', description: 'Hak akses lama tujuan tetap ada, ditambah hak akses dari sumber.' },
    { value: 'replace', title: 'Ganti (replace)', description: 'Seluruh role & permission tujuan diganti persis sama dengan sumber.' },
] as const;

export default function CopyAccess({ users, roles, preview, input }: Props) {
    const { data, setData, processing, errors, post } = useForm<CopyForm>({
        source_type: (input?.source_type as CopyForm['source_type']) ?? 'user',
        source_id: input?.source_id ? String(input.source_id) : '',
        target_ids: (input?.target_ids as number[] | undefined)?.map(Number) ?? [],
        mode: (input?.mode as CopyForm['mode']) ?? 'merge',
        reason: (input?.reason as string | undefined) ?? '',
    });
    const [search, setSearch] = useState('');

    const candidates = useMemo(() => {
        const keyword = search.toLowerCase();

        return users.filter(
            (user) =>
                !(data.source_type === 'user' && String(user.id) === data.source_id) &&
                [user.name, user.email, user.employee_number ?? ''].some((value) => value.toLowerCase().includes(keyword)),
        );
    }, [users, search, data.source_type, data.source_id]);

    const toggleTarget = (id: number, checked: boolean) =>
        setData('target_ids', checked ? [...data.target_ids, id] : data.target_ids.filter((targetId) => targetId !== id));

    const submitPreview: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('access.copy.preview'), { preserveScroll: true });
    };

    const apply = () => post(route('access.copy.store'));

    const changedCount = preview?.filter((row) => row.added.length > 0 || row.removed.length > 0).length ?? 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Salin Hak Akses" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Salin Hak Akses"
                    description="Terapkan role dan permission dari satu pegawai atau satu role ke banyak pegawai sekaligus."
                />

                {preview === null ? (
                    <form onSubmit={submitPreview} className="grid gap-6 lg:grid-cols-2">
                        <section className="grid content-start gap-5 rounded-xl border p-6">
                            <h2 className="font-semibold">1. Sumber hak akses</h2>
                            <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Jenis sumber">
                                {(['user', 'role'] as const).map((type) => (
                                    <button
                                        key={type}
                                        type="button"
                                        role="radio"
                                        aria-checked={data.source_type === type}
                                        onClick={() => {
                                            setData((current) => ({ ...current, source_type: type, source_id: '' }));
                                        }}
                                        className={cn(
                                            'rounded-lg border px-4 py-3 text-sm font-medium transition-colors',
                                            data.source_type === type ? 'border-primary bg-primary/5 text-primary' : 'hover:bg-muted/50',
                                        )}
                                    >
                                        {type === 'user' ? 'Dari pegawai' : 'Dari role/template'}
                                    </button>
                                ))}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="source_id">{data.source_type === 'user' ? 'Pegawai sumber' : 'Role sumber'}</Label>
                                <NativeSelect id="source_id" value={data.source_id} onChange={(e) => setData('source_id', e.target.value)} required>
                                    <option value="">Pilih…</option>
                                    {data.source_type === 'user'
                                        ? users.map((user) => (
                                              <option key={user.id} value={user.id}>
                                                  {user.name} — {user.email}
                                              </option>
                                          ))
                                        : roles.map((role) => (
                                              <option key={role.id} value={role.id}>
                                                  {role.name}
                                                  {role.is_super_admin ? ' (akses penuh)' : ''}
                                              </option>
                                          ))}
                                </NativeSelect>
                                <InputError message={errors.source_id} />
                            </div>

                            <h2 className="mt-2 font-semibold">3. Mode salin</h2>
                            <div className="grid gap-2" role="radiogroup" aria-label="Mode salin">
                                {modes.map((mode) => (
                                    <button
                                        key={mode.value}
                                        type="button"
                                        role="radio"
                                        aria-checked={data.mode === mode.value}
                                        onClick={() => setData('mode', mode.value)}
                                        className={cn(
                                            'rounded-lg border px-4 py-3 text-left transition-colors',
                                            data.mode === mode.value ? 'border-primary bg-primary/5' : 'hover:bg-muted/50',
                                        )}
                                    >
                                        <span className="block text-sm font-medium">{mode.title}</span>
                                        <span className="text-muted-foreground block text-xs">{mode.description}</span>
                                    </button>
                                ))}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="reason">Alasan (dicatat di audit)</Label>
                                <Input
                                    id="reason"
                                    value={data.reason}
                                    onChange={(e) => setData('reason', e.target.value)}
                                    placeholder="Contoh: penyesuaian tugas shift malam"
                                />
                                <InputError message={errors.reason} />
                            </div>
                        </section>

                        <section className="grid content-start gap-4 rounded-xl border p-6">
                            <div className="flex items-center justify-between">
                                <h2 className="font-semibold">2. Pegawai tujuan</h2>
                                <span className="text-muted-foreground text-sm">{data.target_ids.length} dipilih</span>
                            </div>
                            <div className="relative">
                                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama, email, nomor pegawai…"
                                    className="pl-9"
                                    aria-label="Cari pegawai tujuan"
                                />
                            </div>
                            <div className="flex gap-2 text-sm">
                                <button
                                    type="button"
                                    className="text-primary hover:underline"
                                    onClick={() =>
                                        setData('target_ids', Array.from(new Set([...data.target_ids, ...candidates.map((user) => user.id)])))
                                    }
                                >
                                    Pilih semua hasil
                                </button>
                                <span className="text-muted-foreground">·</span>
                                <button type="button" className="text-muted-foreground hover:underline" onClick={() => setData('target_ids', [])}>
                                    Kosongkan
                                </button>
                            </div>
                            <ul className="max-h-96 divide-y overflow-y-auto rounded-lg border">
                                {candidates.map((user) => (
                                    <li key={user.id}>
                                        <label className="hover:bg-muted/40 flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm">
                                            <Checkbox
                                                checked={data.target_ids.includes(user.id)}
                                                onCheckedChange={(checked) => toggleTarget(user.id, checked === true)}
                                            />
                                            <span className="grid flex-1">
                                                <span className="font-medium">{user.name}</span>
                                                <span className="text-muted-foreground text-xs">
                                                    {user.employee_number ?? 'Tanpa data pegawai'} · {user.email}
                                                </span>
                                            </span>
                                            {!user.is_active && <StatusBadge label="Nonaktif" />}
                                        </label>
                                    </li>
                                ))}
                                {candidates.length === 0 && (
                                    <li className="text-muted-foreground px-3 py-6 text-center text-sm">Tidak ada pegawai yang cocok.</li>
                                )}
                            </ul>
                            <InputError message={errors.target_ids ?? Object.entries(errors).find(([key]) => key.startsWith('target_ids.'))?.[1]} />
                            <Button type="submit" disabled={processing || data.source_id === '' || data.target_ids.length === 0}>
                                {processing ? <LoaderCircle className="animate-spin" /> : <Eye />}
                                Pratinjau Perubahan
                            </Button>
                        </section>
                    </form>
                ) : (
                    <section className="grid gap-4">
                        <div className="bg-muted/40 flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center md:justify-between">
                            <p className="text-sm">
                                Mode <strong>{data.mode === 'replace' ? 'Ganti (replace)' : 'Gabungkan (merge)'}</strong> · {preview.length} pegawai
                                tujuan · <strong>{changedCount}</strong> akan berubah. Belum ada yang disimpan.
                            </p>
                            <div className="flex gap-2">
                                <Button variant="outline" onClick={() => router.get(route('access.copy.create'))} disabled={processing}>
                                    <ArrowLeft />
                                    Ubah Pilihan
                                </Button>
                                <Button onClick={apply} disabled={processing || changedCount === 0}>
                                    {processing ? <LoaderCircle className="animate-spin" /> : <Check />}
                                    Konfirmasi & Terapkan
                                </Button>
                            </div>
                        </div>
                        <InputError message={errors.source_id ?? errors.target_ids} />

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Pegawai</th>
                                        <th className="px-4 py-3 font-medium">Role sebelum → sesudah</th>
                                        <th className="px-4 py-3 font-medium">Permission ditambah</th>
                                        <th className="px-4 py-3 font-medium">Permission dicabut</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.map((row) => (
                                        <tr key={row.user_id} className="border-t align-top">
                                            <td className="px-4 py-3">
                                                <span className="font-medium">{row.name}</span>
                                                <span className="text-muted-foreground block text-xs">{row.email}</span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="text-muted-foreground">{row.before.roles.join(', ') || '—'}</span>
                                                <span className="mx-1">→</span>
                                                <strong>{row.after.roles.join(', ') || '—'}</strong>
                                            </td>
                                            <td className="px-4 py-3">
                                                <PermissionList items={row.added} tone="add" />
                                            </td>
                                            <td className="px-4 py-3">
                                                <PermissionList items={row.removed} tone="remove" />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}

function PermissionList({ items, tone }: { items: string[]; tone: 'add' | 'remove' }) {
    if (items.length === 0) {
        return <span className="text-muted-foreground">Tidak ada</span>;
    }

    return (
        <ul className="flex flex-wrap gap-1">
            {items.map((item) => (
                <li
                    key={item}
                    className={cn(
                        'rounded-md px-1.5 py-0.5 font-mono text-xs',
                        tone === 'add'
                            ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300'
                            : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
                    )}
                >
                    {tone === 'add' ? '+' : '−'} {item}
                </li>
            ))}
        </ul>
    );
}
