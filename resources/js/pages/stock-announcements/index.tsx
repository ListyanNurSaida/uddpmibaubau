import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Option } from '@/types/distribution';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Eye, Plus, Sparkles } from 'lucide-react';
import { useState } from 'react';

type AnnouncementRow = {
    id: number;
    code: string;
    title: string;
    blood_groups: string[];
    components: string[];
    location: string;
    starts_at: string | null;
    ends_at: string | null;
    status: string;
    status_label: string;
    is_live: boolean;
    needs_review_at: string | null;
    fulfilled_at: string | null;
    creator: string | null;
    approver: string | null;
};

interface Props {
    records: Paginated<AnnouncementRow>;
    query: TableQuery;
    filters: { status: string; search: string };
    options: { statuses: Option[] };
    can: { create: boolean; create_publication: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Stok', href: '/stock' },
    { title: 'Pengumuman Kebutuhan Stok', href: '/stock/announcements' },
];

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    pending_approval: 'warning',
    approved: 'success',
    needs_review: 'warning',
    rejected: 'danger',
    expired: 'neutral',
    archived: 'info',
};

export default function StockAnnouncementsIndex({ records, query, filters, options, can }: Props) {
    const [status, setStatus] = useState(filters.status);

    const visit = (overrides: Record<string, string>) => {
        router.get(route('stock.announcements.index'), { ...filters, status, ...overrides }, { preserveState: true, replace: true });
    };

    const columns: DataTableColumn<AnnouncementRow>[] = [
        {
            key: 'code',
            header: 'Kode & Judul',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('stock.announcements.show', row.id)} className="text-primary font-medium hover:underline">
                        {row.title}
                    </Link>
                    <span className="text-muted-foreground font-mono text-xs">{row.code}</span>
                </div>
            ),
        },
        {
            key: 'blood_groups',
            header: 'Golongan & Komponen',
            cell: (row) => (
                <div className="flex flex-wrap gap-1">
                    {row.blood_groups.map((bg) => (
                        <Badge key={bg} variant="secondary">
                            {bg}
                        </Badge>
                    ))}
                    {row.components.map((code) => (
                        <Badge key={code} variant="outline">
                            {code}
                        </Badge>
                    ))}
                </div>
            ),
        },
        {
            key: 'starts_at',
            header: 'Periode & Lokasi',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>
                        {formatDateTime(row.starts_at)} – {formatDateTime(row.ends_at)}
                    </span>
                    <span className="text-muted-foreground">{row.location}</span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            sortable: true,
            cell: (row) => (
                <div className="grid justify-items-start gap-1">
                    <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />
                    {row.is_live && <span className="text-xs font-medium text-emerald-700">Tayang di landing page</span>}
                    {row.status === 'needs_review' && (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-amber-700">
                            <AlertTriangle className="size-3" /> Kebutuhan terpenuhi — perlu tinjau
                        </span>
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
                        <Link href={route('stock.announcements.show', row.id)}>
                            <Eye /> Detail
                        </Link>
                    </Button>
                    {can.create_publication && (row.status === 'approved' || row.status === 'needs_review') && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={`${route('publications.create')}?template=pmi_urgent_need&announcement_id=${row.id}`}>
                                <Sparkles /> Poster
                            </Link>
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengumuman Kebutuhan Stok" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengumuman Kebutuhan Stok Darah"
                    description="Kelola ajakan donor sukarela yang informatif dan profesional untuk landing page publik dan Studio Publikasi."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={route('stock.announcements.create')}>
                                    <Plus /> Buat Pengumuman
                                </Link>
                            </Button>
                        )
                    }
                />

                <FilterBar
                    search={filters.search}
                    searchPlaceholder="Kode, judul, atau lokasi…"
                    onSearch={(search) => visit({ search })}
                    onReset={() => {
                        setStatus('');
                        router.get(route('stock.announcements.index'));
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="sa-status">Status</Label>
                        <NativeSelect
                            id="sa-status"
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value);
                                visit({ status: event.target.value });
                            }}
                        >
                            <option value="">Semua status</option>
                            {options.statuses.map((item) => (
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
                    emptyTitle="Belum ada pengumuman kebutuhan stok"
                    emptyDescription="Buat draf pengumuman kebutuhan stok agar dapat ditinjau dan disetujui sebelum tayang ke masyarakat."
                />
            </div>
        </AppLayout>
    );
}
