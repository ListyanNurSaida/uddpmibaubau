import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Option } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface EmployeeRow extends Record<string, unknown> {
    id: number;
    employee_number: string;
    name: string;
    work_unit: string | null;
    position: string | null;
    employment_status: string | null;
    is_active: boolean;
    has_account: boolean;
    account_active: boolean | null;
}

interface Props {
    employees: Paginated<EmployeeRow>;
    query: TableQuery;
    options: { work_units: Option[]; positions: Option[]; employment_statuses: Option[] };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Data Pegawai', href: '/employees' }];

export default function EmployeeIndex({ employees, query, options }: Props) {
    const can = useCan();
    const [filters, setFilters] = useState({
        work_unit_id: String(query.work_unit_id ?? ''),
        position_id: String(query.position_id ?? ''),
        employment_status_id: String(query.employment_status_id ?? ''),
        status: String(query.status ?? ''),
    });

    const apply = (search: string) => {
        router.get(route('employees.index'), { ...query, ...filters, search, page: 1 }, { preserveState: true, replace: true });
    };

    const columns: DataTableColumn<EmployeeRow>[] = [
        { key: 'employee_number', header: 'No. Pegawai', sortable: true, className: 'whitespace-nowrap' },
        {
            key: 'name',
            header: 'Nama',
            sortable: true,
            cell: (row) => (
                <Link href={route('employees.show', row.id)} className="hover:text-primary font-medium">
                    {row.name}
                </Link>
            ),
        },
        { key: 'work_unit', header: 'Unit Kerja' },
        { key: 'position', header: 'Jabatan' },
        { key: 'employment_status', header: 'Status Pegawai' },
        {
            key: 'is_active',
            header: 'Status',
            cell: (row) => <StatusBadge label={row.is_active ? 'Aktif' : 'Nonaktif'} tone={row.is_active ? 'success' : 'neutral'} />,
        },
        {
            key: 'has_account',
            header: 'Akun Login',
            cell: (row) =>
                row.has_account ? (
                    <StatusBadge label={row.account_active ? 'Aktif' : 'Dinonaktifkan'} tone={row.account_active ? 'info' : 'danger'} />
                ) : (
                    <span className="text-muted-foreground text-xs">Belum ada</span>
                ),
        },
    ];

    const filterSelect = (name: keyof typeof filters, label: string, items: Option[]) => (
        <div className="grid gap-1.5 md:w-48">
            <Label htmlFor={`filter-${name}`}>{label}</Label>
            <NativeSelect id={`filter-${name}`} value={filters[name]} onChange={(event) => setFilters({ ...filters, [name]: event.target.value })}>
                <option value="">Semua</option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </NativeSelect>
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Data Pegawai" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Data Pegawai"
                    description="Kelola data kepegawaian, akun login, dan hak akses pegawai."
                    actions={
                        <>
                            {can('employees.export') && (
                                <ExportButton
                                    href={route('employees.export')}
                                    query={query as Record<string, string | number | undefined>}
                                    formats={['xlsx', 'pdf', 'csv']}
                                />
                            )}
                            {can('employees.create') && (
                                <Button asChild>
                                    <Link href={route('employees.create')}>
                                        <Plus />
                                        Tambah Pegawai
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Cari nama, nomor pegawai, email…"
                    onSearch={apply}
                    onReset={() => router.get(route('employees.index'))}
                >
                    {filterSelect('work_unit_id', 'Unit Kerja', options.work_units)}
                    {filterSelect('position_id', 'Jabatan', options.positions)}
                    {filterSelect('employment_status_id', 'Status Pegawai', options.employment_statuses)}
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="filter-status">Keaktifan</Label>
                        <NativeSelect
                            id="filter-status"
                            value={filters.status}
                            onChange={(event) => setFilters({ ...filters, status: event.target.value })}
                        >
                            <option value="">Semua</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </NativeSelect>
                    </div>
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={employees}
                    query={query}
                    emptyTitle="Belum ada data pegawai"
                    emptyDescription="Tambahkan pegawai pertama. Pastikan master unit kerja, jabatan, dan status pegawai sudah diisi."
                />
            </div>
        </AppLayout>
    );
}
