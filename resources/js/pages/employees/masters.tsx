import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface MasterRecord extends Record<string, unknown> {
    id: number;
    code: string | null;
    name: string;
    description: string | null;
    is_active: boolean;
    employees_count: number;
}

interface Props {
    type: string;
    types: Array<{ value: string; label: string }>;
    records: Paginated<MasterRecord>;
    query: TableQuery;
    can: { create: boolean; update: boolean; delete: boolean };
}

export default function EmployeeMasters({ type, types, records, query, can }: Props) {
    const currentLabel = types.find((item) => item.value === type)?.label ?? '';
    const [editing, setEditing] = useState<MasterRecord | null | 'new'>(null);
    const [deleting, setDeleting] = useState<MasterRecord | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [{ title: 'Master Kepegawaian', href: '/employees/masters' }];

    const columns: DataTableColumn<MasterRecord>[] = [
        { key: 'code', header: 'Kode', sortable: true, cell: (row) => row.code ?? '-' },
        { key: 'name', header: 'Nama', sortable: true, cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'description', header: 'Keterangan', cell: (row) => row.description ?? '-' },
        { key: 'employees_count', header: 'Pegawai', className: 'text-right' },
        {
            key: 'is_active',
            header: 'Status',
            cell: (row) => <StatusBadge label={row.is_active ? 'Aktif' : 'Nonaktif'} tone={row.is_active ? 'success' : 'neutral'} />,
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex justify-end gap-1">
                    {can.update && (
                        <Button size="icon" variant="ghost" onClick={() => setEditing(row)} aria-label={`Ubah ${row.name}`}>
                            <Pencil />
                        </Button>
                    )}
                    {can.delete && (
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
            <Head title="Master Kepegawaian" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Master Kepegawaian"
                    description="Unit kerja, jabatan, dan status pegawai. Data yang masih dipakai cukup dinonaktifkan."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus />
                                Tambah {currentLabel}
                            </Button>
                        )
                    }
                />

                <nav className="flex gap-1 border-b" aria-label="Jenis master">
                    {types.map((item) => (
                        <Link
                            key={item.value}
                            href={route('employees.masters.index', item.value)}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                                item.value === type
                                    ? 'border-primary text-primary'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                            aria-current={item.value === type ? 'page' : undefined}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>

                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder={`Cari ${currentLabel.toLowerCase()}…`}
                    onSearch={(search) =>
                        router.get(route('employees.masters.index', type), { ...query, search, page: 1 }, { preserveState: true, replace: true })
                    }
                    onReset={() => router.get(route('employees.masters.index', type))}
                />

                <DataTable columns={columns} data={records} query={query} emptyTitle={`Belum ada ${currentLabel.toLowerCase()}`} />
            </div>

            {editing !== null && (
                <MasterDialog type={type} label={currentLabel} record={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />
            )}

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus ${currentLabel.toLowerCase()} "${deleting?.name}"?`}
                description="Data yang masih dipakai pegawai tidak dapat dihapus."
                confirmLabel="Hapus"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('employees.masters.destroy', [type, deleting.id]), {
                        preserveScroll: true,
                        onFinish: () => setDeleting(null),
                    })
                }
            />
        </AppLayout>
    );
}

function MasterDialog({ type, label, record, onClose }: { type: string; label: string; record: MasterRecord | null; onClose: () => void }) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: record?.code ?? '',
        name: record?.name ?? '',
        description: record?.description ?? '',
        is_active: record?.is_active ?? true,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (record) {
            put(route('employees.masters.update', [type, record.id]), options);
        } else {
            post(route('employees.masters.store', type), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {record ? 'Ubah' : 'Tambah'} {label}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="master-code">Kode (opsional)</Label>
                        <Input id="master-code" value={data.code} onChange={(e) => setData('code', e.target.value)} />
                        <InputError message={errors.code} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="master-name">Nama</Label>
                        <Input id="master-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoFocus />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="master-description">Keterangan</Label>
                        <Input id="master-description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        <InputError message={errors.description} />
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                        Aktif (dapat dipilih pada form pegawai)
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
