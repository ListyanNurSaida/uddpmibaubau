import { PushDeviceCard } from '@/components/notifications/push-device-card';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type FeedItem } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Check, CheckCheck } from 'lucide-react';

type Row = FeedItem & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    query: TableQuery;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notifikasi', href: '/notifications' }];

const filters = [
    { key: '', label: 'Semua' },
    { key: 'unread', label: 'Belum dibaca' },
    { key: 'unacknowledged', label: 'Belum ditindaklanjuti' },
];

export default function NotificationsIndex({ records, query }: Props) {
    const filter = String(query.filter ?? '');
    const post = (name: string, id?: string) => router.post(id ? route(name, id) : route(name), {}, { preserveScroll: true, preserveState: true });

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'created_at',
            header: 'Waktu',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.created_at)}</span>,
        },
        {
            key: 'title',
            header: 'Notifikasi',
            cell: (row) => (
                <div className="grid gap-0.5">
                    {row.url ? (
                        <Link
                            href={row.url}
                            onClick={() => !row.read_at && post('notifications.read', row.id)}
                            className={cn(
                                'text-sm hover:underline',
                                !row.read_at && 'font-semibold',
                                row.urgency === 'emergency' && 'text-destructive',
                            )}
                        >
                            {row.title}
                        </Link>
                    ) : (
                        <span className={cn('text-sm', !row.read_at && 'font-semibold')}>{row.title}</span>
                    )}
                    <span className="text-muted-foreground text-xs">{row.body}</span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) =>
                row.acknowledged_at ? (
                    <StatusBadge label="Ditindaklanjuti" tone="success" />
                ) : row.read_at ? (
                    <StatusBadge label="Dibaca" tone="neutral" />
                ) : (
                    <StatusBadge label="Baru" tone="info" />
                ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) =>
                !row.acknowledged_at && (
                    <Button size="sm" variant="ghost" onClick={() => post('notifications.acknowledge', row.id)}>
                        <Check /> Tindaklanjuti
                    </Button>
                ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notifikasi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Notifikasi"
                    description="Riwayat notifikasi Anda. Notifikasi tidak memuat data pasien; buka tautan untuk rincian sesuai hak akses."
                    actions={
                        <Button variant="outline" onClick={() => post('notifications.read-all')}>
                            <CheckCheck /> Tandai semua dibaca
                        </Button>
                    }
                />
                <PushDeviceCard />
                <nav className="flex flex-wrap gap-1 border-b" aria-label="Filter notifikasi">
                    {filters.map((item) => (
                        <Link
                            key={item.key}
                            href={route('notifications.index', item.key ? { filter: item.key } : {})}
                            preserveState
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                filter === item.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada notifikasi" />
            </div>
        </AppLayout>
    );
}
