import { RequestStatusBadge, UrgencyBadge } from '@/components/distribution/request-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type RequestRow } from '@/types/distribution';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';

type Row = RequestRow & Record<string, unknown>;

interface Props {
    hospital: { id: number; name: string };
    records: Paginated<Row>;
    awaiting: number;
    query: TableQuery;
    can: { create: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Portal Rumah Sakit', href: '/portal' }];

export default function PortalIndex({ hospital, records, awaiting, query, can }: Props) {
    const columns: DataTableColumn<Row>[] = [
        {
            key: 'request_number',
            header: 'No. Permintaan',
            cell: (row) => (
                <Link href={route('portal.requests.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                    {row.request_number}
                </Link>
            ),
        },
        { key: 'patient', header: 'Pasien', cell: (row) => <span className="font-mono text-xs">{row.patient ?? '—'}</span> },
        { key: 'summary', header: 'Kebutuhan', cell: (row) => <span className="text-sm">{row.summary}</span> },
        { key: 'urgency', header: 'Urgensi', cell: (row) => <UrgencyBadge urgency={row.urgency} label={row.urgency_label} /> },
        {
            key: 'created_at',
            header: 'Diajukan',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.created_at)}</span>,
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <RequestStatusBadge status={row.status} label={row.status_label} />
                    {row.progress.dispatched > 0 && (
                        <span className="text-muted-foreground text-xs">
                            Dikirim {row.progress.dispatched}/{row.progress.quantity}
                        </span>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Portal Rumah Sakit" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={hospital.name}
                    description="Ajukan permintaan darah ke UDD dan konfirmasi penerimaan serta penggunaan kantong."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={route('portal.requests.create')}>
                                    <Plus /> Ajukan permintaan
                                </Link>
                            </Button>
                        )
                    }
                />
                {awaiting > 0 && (
                    <p className="rounded-lg border border-sky-300 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-200">
                        {awaiting} kantong menunggu konfirmasi penerimaan/penggunaan dari rumah sakit Anda. Buka permintaan terkait untuk memperbarui
                        statusnya.
                    </p>
                )}
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="No. permintaan…"
                    onSearch={(search) => router.get(route('portal.index'), { search }, { preserveState: true, replace: true })}
                    onReset={() => router.get(route('portal.index'))}
                />
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada permintaan" />
            </div>
        </AppLayout>
    );
}
