import { ConfidentialityBadge, type LetterOptions, LetterStatusBadge } from '@/components/letters/letter-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import { useState } from 'react';

type Row = {
    id: number;
    number: string | null;
    letter_date: string | null;
    subject: string;
    recipient: string;
    category: string | null;
    confidentiality: string;
    confidentiality_label: string;
    status: string;
    status_label: string;
    creator: string | null;
    is_revision: boolean;
    updated_at: string | null;
} & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    tab: string;
    counts: { review: number };
    query: TableQuery;
    options: LetterOptions;
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Surat Keluar', href: '/letters/outgoing' }];
const tabs = [
    { key: 'draft', label: 'Draf' },
    { key: 'review', label: 'Menunggu persetujuan' },
    { key: 'issued', label: 'Terbit' },
    { key: 'archived', label: 'Arsip/Batal' },
    { key: 'all', label: 'Semua' },
];

export default function OutgoingIndex({ records, tab, counts, query, options, can }: Props) {
    const [filters, setFilters] = useState({
        category_id: String(query.category_id ?? ''),
        from: String(query.from ?? ''),
        to: String(query.to ?? ''),
    });
    const apply = (search = String(query.search ?? '')) =>
        router.get(route('letters.outgoing.index'), { ...filters, tab, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('letters.outgoing.export')}?${new URLSearchParams({ tab, search: String(query.search ?? ''), ...filters }).toString()}`;

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'number',
            header: 'Nomor',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('letters.outgoing.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.number ?? `Draf #${row.id}`}
                    </Link>
                    <span className="text-muted-foreground text-xs">
                        {row.letter_date ? formatDate(row.letter_date) : `diubah ${formatDateTime(row.updated_at)}`}
                    </span>
                </div>
            ),
        },
        {
            key: 'subject',
            header: 'Perihal / kepada',
            cell: (row) => (
                <div className="grid max-w-md gap-0.5">
                    <span className="flex flex-wrap items-center gap-1.5 text-sm font-medium">
                        {row.is_revision && <span className="rounded bg-amber-100 px-1 text-[11px] text-amber-800">Ralat</span>}
                        {row.subject}
                        <ConfidentialityBadge value={row.confidentiality} label={row.confidentiality_label} />
                    </span>
                    <span className="text-muted-foreground text-xs">{row.recipient}</span>
                </div>
            ),
        },
        { key: 'category', header: 'Jenis', cell: (row) => <span className="text-sm">{row.category ?? '—'}</span> },
        { key: 'creator', header: 'Pembuat', cell: (row) => <span className="text-sm">{row.creator ?? '—'}</span> },
        { key: 'status', header: 'Status', cell: (row) => <LetterStatusBadge status={row.status} label={row.status_label} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Surat Keluar" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Surat Keluar"
                    description="Nomor final diberikan saat surat disetujui pejabat berwenang; draf tidak memakai nomor."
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
                                    <Link href={route('letters.outgoing.create')}>
                                        <Plus /> Buat surat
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
                            href={route('letters.outgoing.index', { ...filters, tab: item.key })}
                            preserveState
                            className={cn(
                                '-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
                                tab === item.key
                                    ? 'border-primary text-foreground'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                            {item.key === 'review' && counts.review > 0 && (
                                <span className="bg-primary text-primary-foreground rounded-full px-1.5 text-xs">{counts.review}</span>
                            )}
                        </Link>
                    ))}
                </nav>
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Nomor, perihal, penerima…"
                    onSearch={apply}
                    onReset={() => router.get(route('letters.outgoing.index'), { tab })}
                >
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="o-cat">Jenis</Label>
                        <NativeSelect
                            id="o-cat"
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
                    <DateRangeFilter
                        label="Tanggal surat"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                </FilterBar>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada surat" />
            </div>
        </AppLayout>
    );
}
