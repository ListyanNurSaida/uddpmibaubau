import { MessageStatusBadge, type MessageRow } from '@/components/communications/message-ui';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { FileText, RotateCw } from 'lucide-react';
import { useState } from 'react';

type Row = MessageRow & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    counts: Record<string, number>;
    query: TableQuery;
    options: { statuses: Record<string, string>; channels: Record<string, string> };
    resendLimit: number;
    can: { resend: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Komunikasi Penerima', href: '/communications' }];

export default function CommunicationsIndex({ records, counts, query, options, resendLimit, can }: Props) {
    const [filters, setFilters] = useState({ channel: String(query.channel ?? ''), from: String(query.from ?? ''), to: String(query.to ?? '') });
    const [resending, setResending] = useState<Row | null>(null);
    const [processing, setProcessing] = useState(false);
    const status = String(query.status ?? '');

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'queued_at',
            header: 'Diantrekan',
            sortable: true,
            cell: (row) => (
                <Link href={route('communications.show', row.id)} className="text-sm whitespace-nowrap hover:underline">
                    {formatDateTime(row.queued_at)}
                </Link>
            ),
        },
        {
            key: 'request_number',
            header: 'Permintaan',
            cell: (row) => (
                <Link href={route('requests.show', row.request_id)} className="font-mono text-xs font-semibold hover:underline">
                    {row.request_number}
                </Link>
            ),
        },
        {
            key: 'contact',
            header: 'Penerima',
            cell: (row) => (
                <span className="grid text-sm">
                    {row.contact}
                    <span className="text-muted-foreground font-mono text-xs">{row.to_masked}</span>
                </span>
            ),
        },
        {
            key: 'channel',
            header: 'Kanal / template',
            cell: (row) => (
                <span className="grid text-sm">
                    {row.channel_label}
                    <span className="text-muted-foreground text-xs">{row.template}</span>
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <MessageStatusBadge status={row.status} label={row.status_label} simulation={row.simulation} />
                    {row.status === 'failed' && row.last_error && <span className="text-destructive max-w-56 text-xs">{row.last_error}</span>}
                    {row.provider_message_id && <span className="text-muted-foreground font-mono text-[11px]">{row.provider_message_id}</span>}
                </div>
            ),
        },
        { key: 'creator', header: 'Petugas', cell: (row) => <span className="text-sm">{row.creator ?? '—'}</span> },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex justify-end gap-1">
                    {can.resend && row.status === 'failed' && row.manual_resends < resendLimit && (
                        <Button size="sm" variant="ghost" onClick={() => setResending(row)}>
                            <RotateCw /> Kirim ulang
                        </Button>
                    )}
                    <Button size="icon" variant="ghost" asChild aria-label="Detail">
                        <Link href={route('communications.show', row.id)}>
                            <FileText />
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    const visit = (changes: Record<string, string>) =>
        router.get(
            route('communications.index'),
            { search: String(query.search ?? ''), status, ...filters, ...changes, page: 1 },
            { preserveState: true, replace: true },
        );

    const tabs = [{ key: '', label: 'Semua' }, ...Object.entries(options.statuses).map(([key, label]) => ({ key, label }))];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Komunikasi Penerima" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Komunikasi Penerima"
                    description="Log pemberitahuan WhatsApp/SMS kepada pasien/keluarga. Pesan baru dikirim dari halaman permintaan setelah rumah sakit mengonfirmasi penerimaan/penggunaan."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('message-templates.index')}>Template pesan</Link>
                        </Button>
                    }
                />
                <nav className="flex flex-wrap gap-1 border-b" aria-label="Status pesan">
                    {tabs.map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => visit({ status: tab.key })}
                            className={cn(
                                '-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
                                status === tab.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {tab.label}
                            {tab.key !== '' && (
                                <span className="bg-muted rounded-full px-1.5 text-xs tabular-nums">{formatNumber(counts[tab.key] ?? 0)}</span>
                            )}
                        </button>
                    ))}
                </nav>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="No. permintaan…"
                    onSearch={(search) => visit({ search })}
                    onReset={() => router.get(route('communications.index'))}
                >
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="m-channel">Kanal</Label>
                        <NativeSelect id="m-channel" value={filters.channel} onChange={(e) => setFilters({ ...filters, channel: e.target.value })}>
                            <option value="">Semua</option>
                            {Object.entries(options.channels).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <DateRangeFilter
                        label="Tanggal"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada pesan" />
            </div>
            <ConfirmDialog
                open={resending !== null}
                onOpenChange={(open) => !open && setResending(null)}
                title="Kirim ulang pesan?"
                description={`Isi pesan sama seperti sebelumnya. Kirim ulang manual tersisa ${resendLimit - (resending?.manual_resends ?? 0)} kali.`}
                confirmLabel="Kirim ulang"
                processing={processing}
                onConfirm={() =>
                    resending &&
                    router.post(
                        route('communications.resend', resending.id),
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onSuccess: () => setResending(null),
                        },
                    )
                }
            />
        </AppLayout>
    );
}
