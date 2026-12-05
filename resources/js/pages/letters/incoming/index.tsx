import { ConfidentialityBadge, type LetterOptions, LetterStatusBadge } from '@/components/letters/letter-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import { useState } from 'react';

type Row = {
    id: number;
    agenda_number: string;
    received_at: string;
    original_number: string | null;
    sender: string;
    subject: string;
    category: string | null;
    urgency: string;
    urgency_label: string;
    confidentiality: string;
    confidentiality_label: string;
    status: string;
    status_label: string;
    open_dispositions: number;
    overdue: boolean;
} & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    tab: string;
    query: TableQuery;
    options: LetterOptions;
    can: { create: boolean; export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Surat Masuk', href: '/letters/incoming' }];
const tabs = [
    { key: 'active', label: 'Aktif' },
    { key: 'completed', label: 'Selesai' },
    { key: 'archived', label: 'Arsip' },
    { key: 'all', label: 'Semua' },
];

export default function IncomingIndex({ records, tab, query, options, can }: Props) {
    const [filters, setFilters] = useState({
        category_id: String(query.category_id ?? ''),
        urgency: String(query.urgency ?? ''),
        from: String(query.from ?? ''),
        to: String(query.to ?? ''),
    });
    const apply = (search = String(query.search ?? '')) =>
        router.get(route('letters.incoming.index'), { ...filters, tab, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('letters.incoming.export')}?${new URLSearchParams({ tab, search: String(query.search ?? ''), ...filters }).toString()}`;

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'agenda_number',
            header: 'No. Agenda',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('letters.incoming.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.agenda_number}
                    </Link>
                    <span className="text-muted-foreground text-xs">{formatDateTime(row.received_at)}</span>
                </div>
            ),
        },
        {
            key: 'subject',
            header: 'Perihal',
            cell: (row) => (
                <div className="grid max-w-md gap-0.5">
                    <span className="flex flex-wrap items-center gap-1.5 text-sm font-medium">
                        {row.subject} <ConfidentialityBadge value={row.confidentiality} label={row.confidentiality_label} />
                    </span>
                    <span className="text-muted-foreground text-xs">
                        {row.sender}
                        {row.original_number && ` · No. ${row.original_number}`}
                    </span>
                </div>
            ),
        },
        { key: 'category', header: 'Jenis', cell: (row) => <span className="text-sm">{row.category ?? '—'}</span> },
        {
            key: 'urgency',
            header: 'Sifat',
            cell: (row) => <span className={cn('text-sm', row.urgency !== 'normal' && 'text-destructive font-medium')}>{row.urgency_label}</span>,
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <LetterStatusBadge status={row.status} label={row.status_label} />
                    {row.open_dispositions > 0 && (
                        <span className={cn('text-xs', row.overdue ? 'text-destructive' : 'text-muted-foreground')}>
                            {row.open_dispositions} disposisi berjalan{row.overdue && ' · lewat tenggat'}
                        </span>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Surat Masuk" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Surat Masuk"
                    description="Nomor agenda diberikan otomatis; nomor surat dari pengirim dicatat terpisah."
                    actions={
                        <>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Register CSV
                                    </a>
                                </Button>
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={route('letters.incoming.create')}>
                                        <Plus /> Registrasi surat
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                <nav className="flex flex-wrap gap-1 border-b">
                    {tabs.map((item) => (
                        <Link
                            key={item.key}
                            href={route('letters.incoming.index', { ...filters, tab: item.key })}
                            preserveState
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                tab === item.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Agenda, nomor asli, pengirim, perihal…"
                    onSearch={apply}
                    onReset={() => router.get(route('letters.incoming.index'), { tab })}
                >
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="f-cat">Jenis</Label>
                        <NativeSelect
                            id="f-cat"
                            value={filters.category_id}
                            onChange={(e) => setFilters({ ...filters, category_id: e.target.value })}
                        >
                            <option value="">Semua</option>
                            {options.categories.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:w-36">
                        <Label htmlFor="f-urg">Sifat</Label>
                        <NativeSelect id="f-urg" value={filters.urgency} onChange={(e) => setFilters({ ...filters, urgency: e.target.value })}>
                            <option value="">Semua</option>
                            {Object.entries(options.urgencies).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <DateRangeFilter
                        label="Tanggal terima"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada surat masuk" />
            </div>
        </AppLayout>
    );
}
