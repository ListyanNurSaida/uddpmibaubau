import { HospitalStatusBadge } from '@/components/distribution/request-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Option } from '@/types/distribution';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Eye, FileCheck2, MessageSquareText } from 'lucide-react';
import { useState } from 'react';

type OutflowRow = {
    id: number;
    component_id: number;
    component_number: string;
    component_code: string;
    component_name: string;
    blood_group: string;
    compatibility: string;
    compatibility_label: string;
    dispatch_id: number;
    dispatch_number: string;
    dispatched_at: string;
    dispatcher_name: string | null;
    received_by_name: string | null;
    has_dispatch_evidence: boolean;
    request_id: number;
    request_number: string;
    request_status: string;
    request_status_label: string;
    hospital: string;
    approved_by: string | null;
    approved_at: string | null;
    patient: string | null;
    hospital_status: string;
    hospital_status_label: string;
    hospital_status_at: string | null;
    hospital_status_by: string | null;
    hospital_status_reason: string | null;
    has_hospital_evidence: boolean;
    return_received_at: string | null;
    can_communicate: boolean;
    is_notifiable: boolean;
};

type Filters = {
    from: string;
    to: string;
    hospital_id: string;
    component_type_id: string;
    abo: string;
    hospital_status: string;
    search: string;
};

interface Props {
    records: Paginated<OutflowRow>;
    query: TableQuery;
    filters: Filters;
    options: {
        hospitals: Array<{ id: number; name: string }>;
        components: Array<{ id: number; code: string; name: string }>;
        abo: string[];
        hospital_statuses: Option[];
    };
    can: {
        export: boolean;
        print: boolean;
        report: boolean;
        view_patient: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengeluaran Darah', href: '/distributions' }];

export default function DistributionsIndex({ records, query, filters, options, can }: Props) {
    const [local, setLocal] = useState<Filters>(filters);

    const apply = (overrides: Partial<Filters> = {}) => {
        const next = { ...local, ...overrides };
        router.get(route('distributions.index'), next, { preserveState: true, replace: true });
    };

    const reset = () => {
        const empty: Filters = {
            from: '',
            to: '',
            hospital_id: '',
            component_type_id: '',
            abo: '',
            hospital_status: '',
            search: '',
        };
        setLocal(empty);
        router.get(route('distributions.index'), {}, { preserveState: true, replace: true });
    };

    const columns: DataTableColumn<OutflowRow>[] = [
        {
            key: 'c.component_number',
            header: 'Kantong / Komponen',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('distributions.show', row.id)} className="font-mono font-medium hover:underline">
                        {row.component_number}
                    </Link>
                    <span className="text-muted-foreground text-xs">
                        {row.component_code} · {row.blood_group} · {row.compatibility_label}
                    </span>
                </div>
            ),
        },
        {
            key: 'r.request_number',
            header: 'Rumah Sakit & Permintaan',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="font-medium">{row.hospital}</span>
                    <span className="text-muted-foreground text-xs">
                        {row.request_number}
                        {row.patient ? ` · Pasien ${row.patient}` : ''}
                    </span>
                    <span className="text-muted-foreground text-xs">
                        Approval: {row.approved_by ?? '—'}
                        {row.approved_at ? ` (${formatDateTime(row.approved_at)})` : ''}
                    </span>
                </div>
            ),
        },
        {
            key: 'd.dispatched_at',
            header: 'Serah Terima & Petugas',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="font-mono text-xs">{row.dispatch_number}</span>
                    <span className="text-xs">{formatDateTime(row.dispatched_at)}</span>
                    <span className="text-muted-foreground text-xs">
                        Penyerah: {row.dispatcher_name ?? '—'} · Penerima: {row.received_by_name ?? '—'}
                    </span>
                    <div>
                        {row.has_dispatch_evidence ? (
                            <a
                                href={route('dispatches.evidence.show', row.dispatch_id)}
                                target="_blank"
                                rel="noreferrer"
                                className="text-primary inline-flex items-center gap-1 text-xs hover:underline"
                            >
                                <FileCheck2 className="size-3" /> Bukti serah terima
                            </a>
                        ) : (
                            <span className="text-muted-foreground text-xs">Bukti belum diunggah</span>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'blood_request_allocations.hospital_status',
            header: 'Status Pemakaian RS',
            sortable: true,
            cell: (row) => (
                <div className="grid justify-items-start gap-1">
                    <HospitalStatusBadge status={row.hospital_status} label={row.hospital_status_label} />
                    {row.hospital_status_at && <span className="text-muted-foreground text-xs">{formatDateTime(row.hospital_status_at)}</span>}
                    {row.hospital_status === 'returned' && (
                        <Badge variant="outline" className="text-[11px]">
                            {row.return_received_at ? 'Retur diterima UDD' : 'Menunggu retur ke UDD'}
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Aksi',
            cell: (row) => (
                <div className="flex flex-wrap gap-1.5">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('distributions.show', row.id)}>
                            <Eye /> Jejak
                        </Link>
                    </Button>
                    {row.can_communicate && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('communications.create', row.request_id)}>
                                <MessageSquareText /> Pesan
                            </Link>
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengeluaran Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengeluaran Darah & Jejak Pemakaian"
                    description="Pantau seluruh kantong yang telah diserahterimakan, persetujuan permintaan, bukti serah terima, dan konfirmasi pemakaian rumah sakit."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.report && (
                                <Button variant="outline" asChild className="print:hidden">
                                    <Link href={route('distributions.report')}>
                                        <BarChart3 /> Laporan Pemakaian
                                    </Link>
                                </Button>
                            )}
                            {can.export && (
                                <ExportButton
                                    href={route('distributions.export')}
                                    query={filters}
                                    formats={can.print ? ['xlsx', 'pdf', 'csv', 'print'] : ['xlsx', 'pdf', 'csv']}
                                    onPrint={() => window.print()}
                                />
                            )}
                        </div>
                    }
                />

                <FilterBar
                    search={local.search}
                    searchPlaceholder="No. kantong, pengeluaran, permintaan, atau RS…"
                    onSearch={(search) => {
                        setLocal((prev) => ({ ...prev, search }));
                        apply({ search });
                    }}
                    onReset={reset}
                >
                    <DateRangeFilter
                        label="Tanggal pengeluaran"
                        value={{ from: local.from || undefined, to: local.to || undefined }}
                        onChange={(range) => setLocal((prev) => ({ ...prev, from: range.from ?? '', to: range.to ?? '' }))}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-hospital">Rumah sakit</Label>
                        <NativeSelect
                            id="f-hospital"
                            value={local.hospital_id}
                            onChange={(event) => {
                                const hospital_id = event.target.value;
                                setLocal((prev) => ({ ...prev, hospital_id }));
                                apply({ hospital_id });
                            }}
                        >
                            <option value="">Semua RS</option>
                            {options.hospitals.map((hospital) => (
                                <option key={hospital.id} value={hospital.id}>
                                    {hospital.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-component">Komponen</Label>
                        <NativeSelect
                            id="f-component"
                            value={local.component_type_id}
                            onChange={(event) => {
                                const component_type_id = event.target.value;
                                setLocal((prev) => ({ ...prev, component_type_id }));
                                apply({ component_type_id });
                            }}
                        >
                            <option value="">Semua komponen</option>
                            {options.components.map((component) => (
                                <option key={component.id} value={component.id}>
                                    {component.code} — {component.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-abo">Gol. darah</Label>
                        <NativeSelect
                            id="f-abo"
                            value={local.abo}
                            onChange={(event) => {
                                const abo = event.target.value;
                                setLocal((prev) => ({ ...prev, abo }));
                                apply({ abo });
                            }}
                        >
                            <option value="">Semua</option>
                            {options.abo.map((abo) => (
                                <option key={abo} value={abo}>
                                    {abo}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="f-status">Status RS</Label>
                        <NativeSelect
                            id="f-status"
                            value={local.hospital_status}
                            onChange={(event) => {
                                const hospital_status = event.target.value;
                                setLocal((prev) => ({ ...prev, hospital_status }));
                                apply({ hospital_status });
                            }}
                        >
                            <option value="">Semua status</option>
                            {options.hospital_statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={records}
                    query={{ ...query, ...filters }}
                    emptyTitle="Belum ada pengeluaran darah"
                    emptyDescription="Kantong darah yang telah diserahterimakan ke rumah sakit akan tercatat lengkap di sini."
                />
            </div>
        </AppLayout>
    );
}
