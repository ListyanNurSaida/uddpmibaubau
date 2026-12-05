import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import PageHeader from '@/components/shared/page-header';
import { LabStatusBadge } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';

interface Row extends Record<string, unknown> {
    id: number;
    bag_number: string;
    collected_at: string;
    hours_since_collection: number;
    lab_status: string;
    blood_group: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok Darah', href: '/stock' },
    { title: 'Pengolahan', href: '/stock/processing' },
];

export default function ProcessingIndex({ records, query }: { records: Paginated<Row>; query: TableQuery }) {
    const columns: DataTableColumn<Row>[] = [
        { key: 'bag_number', header: 'No. Kantong', cell: (row) => <span className="font-mono text-xs font-semibold">{row.bag_number}</span> },
        {
            key: 'collected_at',
            header: 'Diambil',
            sortable: true,
            cell: (row) => (
                <span className="text-sm whitespace-nowrap">
                    {formatDateTime(row.collected_at)} <span className="text-muted-foreground">({row.hours_since_collection} jam lalu)</span>
                </span>
            ),
        },
        {
            key: 'blood_group',
            header: 'Gol.',
            cell: (row) => row.blood_group ?? <span className="text-muted-foreground text-xs">Belum dikonfirmasi</span>,
        },
        { key: 'lab_status', header: 'Laboratorium', cell: (row) => <LabStatusBadge status={row.lab_status} /> },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <Button size="sm" asChild>
                    <Link href={route('stock.processing.create', row.id)}>Olah</Link>
                </Button>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengolahan Komponen" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Kantong Menunggu Pengolahan"
                    description="Batas waktu pengolahan tiap komponen mengikuti SOP. Kantong terlama ditampilkan lebih dahulu."
                />
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Nomor kantong…"
                    onSearch={(search) => router.get(route('stock.processing.index'), { ...query, search, page: 1 }, { preserveState: true })}
                />
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada kantong yang menunggu pengolahan" />
            </div>
        </AppLayout>
    );
}
