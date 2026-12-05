import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, KeyRound, LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Hospital extends Record<string, unknown> {
    id: number;
    code: string;
    name: string;
    facility_type: string;
    class: string | null;
    ownership: string | null;
    address: string | null;
    city: string | null;
    province: string | null;
    phone: string | null;
    email: string | null;
    contact_person: string | null;
    contact_phone: string | null;
    notes: string | null;
    is_active: boolean;
}

interface Option {
    value: string;
    label: string;
}

interface Props {
    records: Paginated<Hospital>;
    query: TableQuery;
    facilityTypes: Option[];
    ownerships: Option[];
    can: { create: boolean; update: boolean; delete: boolean; export: boolean; manage: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rumah Sakit & Faskes', href: '/settings/hospitals' }];

export default function Hospitals({ records, query, facilityTypes, ownerships, can }: Props) {
    const [editing, setEditing] = useState<Hospital | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Hospital | null>(null);
    const [filters, setFilters] = useState({ facility_type: String(query.facility_type ?? ''), status: String(query.status ?? '') });
    const typeLabel = (value: string) => facilityTypes.find((item) => item.value === value)?.label ?? value;

    const columns: DataTableColumn<Hospital>[] = [
        { key: 'code', header: 'Kode', sortable: true, className: 'font-mono text-xs whitespace-nowrap' },
        {
            key: 'name',
            header: 'Nama',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="font-medium">{row.name}</span>
                    <span className="text-muted-foreground text-xs">
                        {typeLabel(row.facility_type)}
                        {row.class && ` · Kelas ${row.class}`}
                    </span>
                </div>
            ),
        },
        { key: 'city', header: 'Kota', sortable: true, cell: (row) => row.city ?? '-' },
        {
            key: 'contact',
            header: 'Kontak',
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    {row.phone && <span>{row.phone}</span>}
                    {row.contact_person && (
                        <span className="text-muted-foreground">
                            {row.contact_person}
                            {row.contact_phone && ` · ${row.contact_phone}`}
                        </span>
                    )}
                    {!row.phone && !row.contact_person && '-'}
                </div>
            ),
        },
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
                    {can.manage && (
                        <Button size="icon" variant="ghost" asChild aria-label={`Akun portal ${row.name}`} title="Akun portal rumah sakit">
                            <Link href={route('settings.hospitals.accounts.index', row.id)}>
                                <KeyRound />
                            </Link>
                        </Button>
                    )}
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

    const exportUrl = `${route('settings.hospitals.export')}?${new URLSearchParams({ search: String(query.search ?? ''), ...filters }).toString()}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rumah Sakit & Faskes" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Rumah Sakit & Fasilitas Kesehatan"
                    description="Daftar faskes penerima darah. Akun portal rumah sakit diatur pada modul Permintaan (Task 7)."
                    actions={
                        <>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                            {can.create && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus /> Tambah Faskes
                                </Button>
                            )}
                        </>
                    }
                />
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Cari nama, kode, kota…"
                    onSearch={(search) =>
                        router.get(
                            route('settings.hospitals.index'),
                            { ...query, ...filters, search, page: 1 },
                            { preserveState: true, replace: true },
                        )
                    }
                    onReset={() => router.get(route('settings.hospitals.index'))}
                >
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="filter-type">Jenis</Label>
                        <NativeSelect
                            id="filter-type"
                            value={filters.facility_type}
                            onChange={(e) => setFilters({ ...filters, facility_type: e.target.value })}
                        >
                            <option value="">Semua jenis</option>
                            {facilityTypes.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="filter-status">Status</Label>
                        <NativeSelect id="filter-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                            <option value="">Semua</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </NativeSelect>
                    </div>
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada fasilitas kesehatan" />
            </div>

            {editing !== null && (
                <HospitalDialog
                    hospital={editing === 'new' ? null : editing}
                    facilityTypes={facilityTypes}
                    ownerships={ownerships}
                    onClose={() => setEditing(null)}
                />
            )}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Arsipkan "${deleting?.name}"?`}
                description="Faskes yang diarsipkan tidak dapat dipilih pada permintaan baru. Riwayat tetap tersimpan."
                confirmLabel="Arsipkan"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.hospitals.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })
                }
            />
        </AppLayout>
    );
}

function HospitalDialog({
    hospital,
    facilityTypes,
    ownerships,
    onClose,
}: {
    hospital: Hospital | null;
    facilityTypes: Option[];
    ownerships: Option[];
    onClose: () => void;
}) {
    const value = (key: keyof Hospital) => (hospital?.[key] === null || hospital?.[key] === undefined ? '' : String(hospital[key]));
    const { data, setData, post, put, processing, errors, transform } = useForm({
        code: value('code'),
        name: value('name'),
        facility_type: value('facility_type') || 'hospital',
        class: value('class'),
        ownership: value('ownership'),
        address: value('address'),
        city: value('city'),
        province: value('province'),
        phone: value('phone'),
        email: value('email'),
        contact_person: value('contact_person'),
        contact_phone: value('contact_phone'),
        notes: value('notes'),
        is_active: hospital?.is_active ?? true,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => Object.fromEntries(Object.entries(values).map(([key, item]) => [key, item === '' ? null : item])) as typeof values);
        const options = { preserveScroll: true, onSuccess: onClose };

        if (hospital) {
            put(route('settings.hospitals.update', hospital.id), options);
        } else {
            post(route('settings.hospitals.store'), options);
        }
    };

    const text = (key: keyof typeof data & string, label: string, type = 'text') => (
        <div className="grid gap-2">
            <Label htmlFor={`hospital-${key}`}>{label}</Label>
            <Input id={`hospital-${key}`} type={type} value={String(data[key] ?? '')} onChange={(e) => setData(key, e.target.value as never)} />
            <InputError message={errors[key]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{hospital ? 'Ubah Fasilitas Kesehatan' : 'Tambah Fasilitas Kesehatan'}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-[1fr_2fr]">
                        {text('code', 'Kode')}
                        {text('name', 'Nama')}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="hospital-type">Jenis</Label>
                            <NativeSelect id="hospital-type" value={data.facility_type} onChange={(e) => setData('facility_type', e.target.value)}>
                                {facilityTypes.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.facility_type} />
                        </div>
                        {text('class', 'Kelas')}
                        <div className="grid gap-2">
                            <Label htmlFor="hospital-ownership">Kepemilikan</Label>
                            <NativeSelect id="hospital-ownership" value={data.ownership} onChange={(e) => setData('ownership', e.target.value)}>
                                <option value="">Pilih…</option>
                                {ownerships.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </div>
                    {text('address', 'Alamat')}
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('city', 'Kota/Kabupaten')}
                        {text('province', 'Provinsi')}
                        {text('phone', 'Telepon', 'tel')}
                        {text('email', 'Email', 'email')}
                        {text('contact_person', 'Narahubung (bank darah RS)')}
                        {text('contact_phone', 'Telepon narahubung', 'tel')}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="hospital-notes">Catatan</Label>
                        <Textarea id="hospital-notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} />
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
