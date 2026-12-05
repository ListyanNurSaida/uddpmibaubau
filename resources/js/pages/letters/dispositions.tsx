import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import PageHeader from '@/components/shared/page-header';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link } from '@inertiajs/react';

type Row = {
    id: number;
    letter_id: number;
    agenda_number: string;
    subject: string;
    sender: string;
    from: string | null;
    to: string | null;
    instruction: string;
    priority: string;
    priority_label: string;
    due_date: string | null;
    overdue: boolean;
    status: string;
    status_label: string;
    response: string | null;
    created_at: string | null;
} & Record<string, unknown>;

interface Props {
    records: Paginated<Row>;
    tab: string;
    counts: { open: number; overdue: number };
    query: TableQuery;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Disposisi Saya', href: '/letters/dispositions' }];
const tabs = [
    { key: 'open', label: 'Perlu ditindaklanjuti' },
    { key: 'done', label: 'Selesai' },
    { key: 'sent', label: 'Yang saya berikan' },
];

export default function Dispositions({ records, tab, counts, query }: Props) {
    const columns: DataTableColumn<Row>[] = [
        {
            key: 'created_at',
            header: 'Surat',
            sortable: true,
            cell: (row) => (
                <div className="grid max-w-md gap-0.5">
                    <Link href={route('letters.incoming.show', row.letter_id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.agenda_number}
                    </Link>
                    <span className="text-sm">{row.subject}</span>
                    <span className="text-muted-foreground text-xs">
                        {row.sender} · {formatDateTime(row.created_at)}
                    </span>
                </div>
            ),
        },
        {
            key: 'instruction',
            header: tab === 'sent' ? 'Kepada / instruksi' : 'Dari / instruksi',
            cell: (row) => (
                <div className="grid max-w-sm gap-0.5 text-sm">
                    <span className="font-medium">{tab === 'sent' ? row.to : row.from}</span>
                    <span className="text-muted-foreground line-clamp-2">{row.instruction}</span>
                </div>
            ),
        },
        {
            key: 'due_date',
            header: 'Tenggat',
            sortable: true,
            cell: (row) => (
                <span className={cn('text-sm whitespace-nowrap', row.overdue && 'text-destructive font-semibold')}>
                    {row.due_date ? formatDate(row.due_date) : '—'}
                    {row.priority !== 'normal' && <span className="text-destructive block text-xs">{row.priority_label}</span>}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <span className="grid text-sm">
                    {row.status_label}
                    {row.response && <span className="text-muted-foreground line-clamp-2 text-xs">{row.response}</span>}
                </span>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Disposisi Saya" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Disposisi Saya"
                    description={`${counts.open} disposisi perlu ditindaklanjuti${counts.overdue ? `, ${counts.overdue} melewati tenggat` : ''}. Buka surat untuk mengisi tindak lanjut.`}
                />
                <nav className="flex flex-wrap gap-1 border-b">
                    {tabs.map((item) => (
                        <Link
                            key={item.key}
                            href={route('letters.dispositions.index', { tab: item.key })}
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
                <DataTable columns={columns} data={records} query={query} emptyTitle="Tidak ada disposisi" />
            </div>
        </AppLayout>
    );
}
