import EligibilityBadge from '@/components/donor/eligibility-badge';
import ScanInput from '@/components/donor/scan-input';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Copy, Download, UserPlus } from 'lucide-react';
import { useState } from 'react';

export interface ValueLabel {
    value: string;
    label: string;
}

export interface DonorOptions {
    blood_groups: ValueLabel[];
    rhesus: ValueLabel[];
    categories: ValueLabel[];
    identity_types: ValueLabel[];
    eligibility: ValueLabel[];
    location_types: ValueLabel[];
}

interface DonorRow extends Record<string, unknown> {
    id: number;
    donor_number: string;
    name: string;
    gender: 'L' | 'P';
    identity: string | null;
    phone: string | null;
    city: string | null;
    age: number | null;
    blood_group_label: string | null;
    default_category: string;
    eligibility: string;
    deferred_until: string | null;
    donation_count: number;
    last_donation_at: string | null;
    is_active: boolean;
}

interface Props {
    records: Paginated<DonorRow>;
    query: TableQuery;
    options: DonorOptions;
    can: { create: boolean; export: boolean; merge: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Data Pendonor', href: '/donors' }];

const filterKeys = ['blood_group', 'rhesus', 'category', 'eligibility', 'status', 'donated_from', 'donated_to'] as const;

export default function DonorIndex({ records, query, options, can }: Props) {
    const [filters, setFilters] = useState<Record<(typeof filterKeys)[number], string>>(
        Object.fromEntries(filterKeys.map((key) => [key, String(query[key] ?? '')])) as Record<(typeof filterKeys)[number], string>,
    );
    const categoryLabel = (value: string) => options.categories.find((item) => item.value === value)?.label ?? value;

    const columns: DataTableColumn<DonorRow>[] = [
        {
            key: 'name',
            header: 'Pendonor',
            sortable: true,
            cell: (row) => (
                <Link href={route('donors.show', row.id)} className="grid gap-0.5">
                    <span className="font-medium hover:underline">{row.name}</span>
                    <span className="text-muted-foreground font-mono text-xs">
                        {row.donor_number}
                        {row.identity && ` · ${row.identity}`}
                    </span>
                </Link>
            ),
        },
        {
            key: 'blood_group_label',
            header: 'Gol.',
            cell: (row) => <span className="font-semibold">{row.blood_group_label ?? '—'}</span>,
        },
        {
            key: 'profile',
            header: 'JK / Usia',
            cell: (row) => (
                <span className="text-sm whitespace-nowrap">
                    {row.gender === 'P' ? 'P' : 'L'}
                    {row.age !== null && ` · ${row.age} th`}
                </span>
            ),
        },
        { key: 'phone', header: 'Telepon', cell: (row) => <span className="text-sm whitespace-nowrap">{row.phone ?? '—'}</span> },
        { key: 'default_category', header: 'Kategori', cell: (row) => <span className="text-sm">{categoryLabel(row.default_category)}</span> },
        { key: 'eligibility', header: 'Kelayakan', cell: (row) => <EligibilityBadge status={row.eligibility} deferredUntil={row.deferred_until} /> },
        {
            key: 'last_donation_at',
            header: 'Donasi terakhir',
            sortable: true,
            cell: (row) => (
                <div className="grid text-sm">
                    <span>{row.last_donation_at ? formatDate(row.last_donation_at) : '—'}</span>
                    <span className="text-muted-foreground text-xs">{row.donation_count}× donasi</span>
                </div>
            ),
        },
    ];

    const apply = (search = String(query.search ?? '')) =>
        router.get(route('donors.index'), { ...query, ...filters, search, page: 1 }, { preserveState: true, replace: true });

    const exportUrl = `${route('donors.export')}?${new URLSearchParams({ search: String(query.search ?? ''), ...filters }).toString()}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Data Pendonor" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Data Pendonor"
                    description="Registrasi, pencarian, dan riwayat pendonor. Cari dengan nama, nomor pendonor, NIK, atau telepon."
                    actions={
                        <>
                            {can.merge && (
                                <Button variant="outline" asChild>
                                    <Link href={route('donors.duplicates')}>
                                        <Copy /> Tinjau Duplikat
                                    </Link>
                                </Button>
                            )}
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={route('donors.create')}>
                                        <UserPlus /> Pendonor Baru
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid gap-1.5 md:max-w-md">
                    <Label htmlFor="scan-donor">Pindai kartu pendonor</Label>
                    <ScanInput id="scan-donor" placeholder="Nomor pendonor…" onScan={(code) => router.get(route('donors.lookup'), { code })} />
                </div>

                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Nama, no. pendonor, NIK, telepon…"
                    onSearch={apply}
                    onReset={() => router.get(route('donors.index'))}
                >
                    <div className="grid gap-1.5 md:w-28">
                        <Label htmlFor="f-group">Gol. darah</Label>
                        <NativeSelect
                            id="f-group"
                            value={filters.blood_group}
                            onChange={(e) => setFilters({ ...filters, blood_group: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.blood_groups.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-32">
                        <Label htmlFor="f-rh">Rhesus</Label>
                        <NativeSelect id="f-rh" value={filters.rhesus} onChange={(e) => setFilters({ ...filters, rhesus: e.target.value })}>
                            <option value="">Semua</option>
                            {options.rhesus.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-40">
                        <Label htmlFor="f-cat">Kategori</Label>
                        <NativeSelect id="f-cat" value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })}>
                            <option value="">Semua</option>
                            {options.categories.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="f-elig">Kelayakan</Label>
                        <NativeSelect
                            id="f-elig"
                            value={filters.eligibility}
                            onChange={(e) => setFilters({ ...filters, eligibility: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.eligibility.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-from">Donasi dari</Label>
                        <Input
                            id="f-from"
                            type="date"
                            value={filters.donated_from}
                            onChange={(e) => setFilters({ ...filters, donated_from: e.target.value })}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-to">sampai</Label>
                        <Input
                            id="f-to"
                            type="date"
                            value={filters.donated_to}
                            onChange={(e) => setFilters({ ...filters, donated_to: e.target.value })}
                        />
                    </div>
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={records}
                    query={query}
                    emptyTitle="Belum ada pendonor"
                    emptyDescription="Daftarkan pendonor baru atau ubah filter pencarian."
                />
            </div>
        </AppLayout>
    );
}
