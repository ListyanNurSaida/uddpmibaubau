import PermissionMatrix, { type PermissionMatrixGroup } from '@/components/access/permission-matrix';
import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    role: { id: number; name: string; description: string | null; is_system: boolean; permissions: string[]; users_count: number } | null;
    matrix: PermissionMatrixGroup[];
    actions: Record<string, string>;
}

export default function RoleForm({ role, matrix, actions }: Props) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        permissions: role?.permissions ?? [],
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Role & Permission', href: '/access/roles' },
        { title: role ? 'Ubah Role' : 'Tambah Role', href: '#' },
    ];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (role) {
            put(route('access.roles.update', role.id));
        } else {
            post(route('access.roles.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={role ? `Ubah Role ${role.name}` : 'Tambah Role'} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={role ? `Ubah Role: ${role.name}` : 'Tambah Role'}
                    description={
                        role
                            ? `Perubahan berlaku langsung untuk ${role.users_count} pengguna dengan role ini.`
                            : 'Pilih aksi yang diizinkan untuk setiap modul.'
                    }
                />

                <section className="grid gap-4 rounded-xl border p-6 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nama role</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="description">Keterangan</Label>
                        <Input id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        <InputError message={errors.description} />
                    </div>
                </section>

                <section className="grid gap-2">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Hak akses</h2>
                        <span className="text-muted-foreground text-sm">{data.permissions.length} permission dipilih</span>
                    </div>
                    <PermissionMatrix
                        matrix={matrix}
                        actions={actions}
                        value={data.permissions}
                        onChange={(value) => setData('permissions', value)}
                    />
                    <InputError message={errors.permissions} />
                </section>

                <div className="flex justify-end gap-2">
                    <Button variant="outline" asChild>
                        <Link href={route('access.roles.index')}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Role
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
