import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Copy, LayoutTemplate, Plus, Sparkles } from 'lucide-react';
import { useState } from 'react';

interface PublicationRow extends Record<string, unknown> {
    id: number;
    code: string;
    title: string;
    category_label: string;
    preset_label: string;
    width_px: number;
    height_px: number;
    aspect_ratio: string;
    is_template: boolean;
    version: number;
    status: string;
    status_label: string;
    creator_name: string;
    updated_at: string;
}

interface Props {
    publications: Paginated<PublicationRow>;
    officialTemplates: Array<{
        key: string;
        name: string;
        category_label: string;
        preset_label: string;
        description: string;
    }>;
    savedTemplates: Array<{
        id: number;
        code: string;
        title: string;
        preset_key: string;
        width_px: number;
        height_px: number;
    }>;
    filters: TableQuery & { category?: string | null; status?: string | null; templates?: number | null };
    options: { categories: Record<string, string>; statuses: Record<string, string> };
    can: { create: boolean };
    activeAnnouncements?: Array<{
        id: number;
        code: string;
        title: string;
        blood_groups: string[];
        ends_at: string | null;
    }>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Studio Publikasi', href: '/publications' }];

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    in_review: 'warning',
    approved: 'success',
    rejected: 'danger',
    archived: 'info',
};

export default function PublicationIndex({
    publications,
    officialTemplates,
    savedTemplates,
    filters,
    options,
    can,
    activeAnnouncements = [],
}: Props) {
    const [category, setCategory] = useState(filters.category ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    const visit = (overrides: Record<string, string | number | undefined>) => {
        router.get(
            route('publications.index'),
            {
                ...filters,
                category: category || undefined,
                status: status || undefined,
                page: 1,
                ...overrides,
            },
            { preserveState: true, replace: true },
        );
    };

    const columns: DataTableColumn<PublicationRow>[] = [
        { key: 'code', header: 'Kode', sortable: true, cell: (row) => <span className="font-mono text-xs">{row.code}</span> },
        {
            key: 'title',
            header: 'Judul & Kategori',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('publications.edit', row.id)} className="text-primary font-medium hover:underline">
                        {row.title}
                    </Link>
                    <span className="text-muted-foreground text-xs">
                        {row.category_label}
                        {row.is_template ? ' · Template Tersimpan' : ''}
                    </span>
                </div>
            ),
        },
        {
            key: 'preset_key',
            header: 'Ukuran Kanvas',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>{row.preset_label}</span>
                    <span className="text-muted-foreground tabular-nums">
                        {row.width_px} × {row.height_px} px ({row.aspect_ratio})
                    </span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status & Versi',
            sortable: true,
            cell: (row) => (
                <div className="flex items-center gap-1.5">
                    <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />
                    <span className="text-muted-foreground text-xs">v{row.version}</span>
                </div>
            ),
        },
        {
            key: 'updated_at',
            header: 'Diperbarui',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>{formatDateTime(row.updated_at)}</span>
                    <span className="text-muted-foreground">{row.creator_name}</span>
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) =>
                can.create ? (
                    <Button size="sm" variant="ghost" onClick={() => router.post(route('publications.duplicate', row.id))}>
                        <Copy className="size-3.5" /> Duplikasi
                    </Button>
                ) : null,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Studio Publikasi Media Sosial" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Studio Publikasi Media Sosial"
                    description="Buat materi stok darah, jadwal donor, kegiatan, edukasi, dan pengumuman resmi PMI dalam format Instagram, Facebook, TikTok, A4, atau kustom."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={route('publications.create')}>
                                    <Plus /> Desain Baru
                                </Link>
                            </Button>
                        )
                    }
                />

                {can.create && activeAnnouncements.length > 0 && (
                    <section className="grid gap-3 rounded-xl border border-red-200 bg-red-50/40 p-4 dark:border-red-950 dark:bg-red-950/20">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <Sparkles className="text-primary size-4" /> Pengumuman Kebutuhan Stok Aktif
                        </div>
                        <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                            {activeAnnouncements.map((item) => (
                                <div key={item.id} className="flex flex-col justify-between gap-2 rounded-lg border bg-white p-3 dark:bg-neutral-950">
                                    <div className="grid gap-1">
                                        <span className="text-muted-foreground font-mono text-xs">
                                            {item.code} · {item.blood_groups.join(', ')}
                                        </span>
                                        <h3 className="text-sm font-semibold">{item.title}</h3>
                                        {item.ends_at && (
                                            <span className="text-muted-foreground text-xs">Berlaku s.d. {formatDateTime(item.ends_at)}</span>
                                        )}
                                    </div>
                                    <Button size="sm" asChild>
                                        <Link href={`${route('publications.create')}?template=pmi_urgent_need&announcement_id=${item.id}`}>
                                            Buat Poster Kebutuhan Stok
                                        </Link>
                                    </Button>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {can.create && (
                    <section className="grid gap-3">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <Sparkles className="text-primary size-4" /> Template Resmi UDD PMI
                        </div>
                        <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                            {officialTemplates.map((tpl) => (
                                <div key={tpl.key} className="flex flex-col justify-between gap-3 rounded-xl border p-4">
                                    <div className="grid gap-1">
                                        <span className="text-muted-foreground text-xs">
                                            {tpl.category_label} · {tpl.preset_label}
                                        </span>
                                        <h3 className="text-sm font-semibold">{tpl.name}</h3>
                                        <p className="text-muted-foreground text-xs">{tpl.description}</p>
                                    </div>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={`${route('publications.create')}?template=${tpl.key}`}>Gunakan Template</Link>
                                    </Button>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {can.create && savedTemplates.length > 0 && (
                    <section className="grid gap-3">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <LayoutTemplate className="text-primary size-4" /> Template Tersimpan Tim
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {savedTemplates.map((tpl) => (
                                <Button key={tpl.id} size="sm" variant="secondary" asChild>
                                    <Link href={`${route('publications.create')}?from=${tpl.id}`}>
                                        {tpl.title} ({tpl.width_px}×{tpl.height_px})
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    </section>
                )}

                <FilterBar
                    search={filters.search ?? ''}
                    searchPlaceholder="Cari kode atau judul desain…"
                    onSearch={(search) => visit({ search: search || undefined })}
                    onReset={() => {
                        setCategory('');
                        setStatus('');
                        router.get(route('publications.index'));
                    }}
                >
                    <NativeSelect aria-label="Kategori" value={category} onChange={(e) => setCategory(e.target.value)} className="md:w-44">
                        <option value="">Semua kategori</option>
                        {Object.entries(options.categories).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect aria-label="Status" value={status} onChange={(e) => setStatus(e.target.value)} className="md:w-44">
                        <option value="">Semua status</option>
                        {Object.entries(options.statuses).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={publications}
                    query={filters}
                    emptyTitle="Belum ada materi publikasi"
                    emptyDescription="Mulai dari salah satu template resmi UDD PMI di atas atau buat desain baru."
                />
            </div>
        </AppLayout>
    );
}
