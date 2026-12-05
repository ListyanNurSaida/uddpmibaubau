import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Row extends Record<string, unknown> {
    id: number;
    direction: 'out' | 'in';
    reason: string;
    status: string;
    review_note: string | null;
    component: { id: number; number: string; type: string | null; status: string };
    requester: string | null;
    reviewer: string | null;
    created_at: string;
    reviewed_at: string | null;
    can_review: boolean;
}

interface Props {
    records: Paginated<Row>;
    status: string;
    query: TableQuery;
    can: { approve: boolean; reject: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok Darah', href: '/stock' },
    { title: 'Penyesuaian', href: '/stock/adjustments' },
];

export default function Adjustments({ records, status, query, can }: Props) {
    const [review, setReview] = useState<{ row: Row; decision: 'approve' | 'reject' } | null>(null);

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'created_at',
            header: 'Diajukan',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.created_at)}</span>,
        },
        {
            key: 'component',
            header: 'Kantong',
            cell: (row) => (
                <Link href={route('stock.components.show', row.component.id)} className="grid hover:underline">
                    <span className="font-mono text-xs font-semibold">{row.component.number}</span>
                    <span className="text-muted-foreground text-xs">{row.component.type}</span>
                </Link>
            ),
        },
        {
            key: 'direction',
            header: 'Jenis',
            cell: (row) => (
                <StatusBadge
                    label={row.direction === 'out' ? 'Hapus bukukan (−1)' : 'Ditemukan (+1)'}
                    tone={row.direction === 'out' ? 'warning' : 'info'}
                />
            ),
        },
        {
            key: 'reason',
            header: 'Alasan & bukti',
            cell: (row) => (
                <div className="grid max-w-md gap-0.5 text-sm">
                    <span>{row.reason}</span>
                    <a href={route('stock.adjustments.evidence', row.id)} target="_blank" rel="noopener" className="text-primary text-xs underline">
                        Lihat bukti
                    </a>
                </div>
            ),
        },
        {
            key: 'people',
            header: 'Petugas',
            cell: (row) => (
                <div className="grid text-xs">
                    <span>Pengaju: {row.requester ?? '—'}</span>
                    {row.reviewer && (
                        <span className="text-muted-foreground">
                            Peninjau: {row.reviewer}
                            {row.review_note && ` — ${row.review_note}`}
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) =>
                row.can_review ? (
                    <div className="flex justify-end gap-1">
                        {can.reject && (
                            <Button size="sm" variant="outline" onClick={() => setReview({ row, decision: 'reject' })}>
                                Tolak
                            </Button>
                        )}
                        {can.approve && (
                            <Button size="sm" onClick={() => setReview({ row, decision: 'approve' })}>
                                Setujui
                            </Button>
                        )}
                    </div>
                ) : row.status === 'pending' ? (
                    <span className="text-muted-foreground text-xs">Menunggu petugas lain</span>
                ) : null,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Penyesuaian Stok" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Penyesuaian Stok"
                    description="Pengajuan dibuat dari halaman kantong (tombol Penyesuaian) dengan alasan dan bukti. Persetujuan oleh petugas lain yang berwenang."
                />
                <div className="flex gap-1 border-b">
                    {[
                        ['pending', 'Menunggu'],
                        ['approved', 'Disetujui'],
                        ['rejected', 'Ditolak'],
                    ].map(([key, label]) => (
                        <Link
                            key={key}
                            href={route('stock.adjustments.index', { status: key })}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm',
                                status === key ? 'border-primary text-primary font-medium' : 'text-muted-foreground border-transparent',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </div>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada pengajuan" />
            </div>
            <ConfirmDialog
                open={review !== null}
                onOpenChange={(open) => !open && setReview(null)}
                title={review?.decision === 'approve' ? `Setujui penyesuaian ${review.row.component.number}?` : 'Tolak pengajuan?'}
                description={
                    review?.decision === 'approve'
                        ? 'Stok akan berubah dan tercatat di kartu stok dengan nama Anda sebagai penyetuju.'
                        : 'Stok tidak berubah.'
                }
                confirmLabel={review?.decision === 'approve' ? 'Setujui' : 'Tolak'}
                destructive={review?.decision === 'reject'}
                requireReason={review?.decision === 'reject'}
                onConfirm={(note) =>
                    review &&
                    router.post(
                        route(review.decision === 'approve' ? 'stock.adjustments.approve' : 'stock.adjustments.reject', review.row.id),
                        { note },
                        { preserveScroll: true, onFinish: () => setReview(null) },
                    )
                }
            />
        </AppLayout>
    );
}
