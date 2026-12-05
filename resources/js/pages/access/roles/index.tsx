import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface RoleRow extends Record<string, unknown> {
    id: number;
    name: string;
    description: string | null;
    is_super_admin: boolean;
    is_system: boolean;
    users_count: number;
    permissions_count: number;
    can_update: boolean;
    can_delete: boolean;
}

interface Props {
    roles: Paginated<RoleRow>;
    query: TableQuery;
    can: { create: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Role & Permission', href: '/access/roles' }];

export default function RoleIndex({ roles, query, can }: Props) {
    const [deleting, setDeleting] = useState<RoleRow | null>(null);

    const columns: DataTableColumn<RoleRow>[] = [
        {
            key: 'name',
            header: 'Role',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="font-medium">{row.name}</span>
                    {row.description && <span className="text-muted-foreground text-xs">{row.description}</span>}
                </div>
            ),
        },
        {
            key: 'type',
            header: 'Jenis',
            cell: (row) =>
                row.is_super_admin ? (
                    <StatusBadge label="Akses penuh" tone="danger" />
                ) : row.is_system ? (
                    <StatusBadge label="Bawaan" tone="info" />
                ) : (
                    <StatusBadge label="Kustom" />
                ),
        },
        {
            key: 'permissions_count',
            header: 'Permission',
            cell: (row) => (row.is_super_admin ? 'Semua' : row.permissions_count),
            className: 'text-right',
        },
        { key: 'users_count', header: 'Pengguna', className: 'text-right' },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex justify-end gap-1">
                    {row.can_update && (
                        <Button size="icon" variant="ghost" asChild>
                            <Link href={route('access.roles.edit', row.id)} aria-label={`Ubah ${row.name}`}>
                                <Pencil />
                            </Link>
                        </Button>
                    )}
                    {row.can_delete && (
                        <Button
                            size="icon"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() => setDeleting(row)}
                            aria-label={`Hapus ${row.name}`}
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Role & Permission" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Role & Permission"
                    description="Atur kumpulan hak akses (role) yang diberikan kepada pegawai."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={route('access.roles.create')}>
                                    <Plus />
                                    Tambah Role
                                </Link>
                            </Button>
                        )
                    }
                />
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Cari role…"
                    onSearch={(search) =>
                        router.get(route('access.roles.index'), { ...query, search, page: 1 }, { preserveState: true, replace: true })
                    }
                    onReset={() => router.get(route('access.roles.index'))}
                />
                <DataTable columns={columns} data={roles} query={query} emptyTitle="Belum ada role" />
            </div>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus role "${deleting?.name}"?`}
                description="Role yang masih dipakai pengguna tidak dapat dihapus."
                confirmLabel="Hapus"
                destructive
                onConfirm={() => deleting && router.delete(route('access.roles.destroy', deleting.id), { onFinish: () => setDeleting(null) })}
            />
        </AppLayout>
    );
}
