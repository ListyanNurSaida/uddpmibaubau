import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, router } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { useState } from 'react';

type AuditRow = {
    id: number;
    event: string;
    user: string;
    auditable_type: string | null;
    auditable_id: number | string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    metadata: Record<string, unknown> | null;
    reason: string | null;
    ip_address: string | null;
    created_at: string | null;
};

type Filters = {
    event: string;
    user_id: string;
    from: string;
    to: string;
    search: string;
};

interface Props {
    records: Paginated<AuditRow>;
    query: TableQuery;
    filters: Filters;
    options: {
        users: Array<{ id: number; name: string }>;
        domains: Array<{ value: string; label: string }>;
    };
    can: { export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Log Audit Sistem', href: '/audit' }];

export default function AuditIndex({ records, query, filters, options, can }: Props) {
    const [local, setLocal] = useState<Filters>(filters);
    const [selected, setSelected] = useState<AuditRow | null>(null);

    const apply = (overrides: Partial<Filters> = {}) => {
        router.get(route('audit.index'), { ...local, ...overrides }, { preserveState: true, replace: true });
    };

    const reset = () => {
        const empty: Filters = { event: '', user_id: '', from: '', to: '', search: '' };
        setLocal(empty);
        router.get(route('audit.index'));
    };

    const columns: DataTableColumn<AuditRow>[] = [
        {
            key: 'created_at',
            header: 'Waktu & Aktor',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span className="font-medium">{row.user}</span>
                    <span className="text-muted-foreground">{formatDateTime(row.created_at)}</span>
                    {row.ip_address && <span className="text-muted-foreground font-mono text-[11px]">{row.ip_address}</span>}
                </div>
            ),
        },
        {
            key: 'event',
            header: 'Event & Subjek',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-1">
                    <span className="font-mono text-xs font-semibold">{row.event}</span>
                    <div className="flex flex-wrap gap-1">
                        {row.auditable_type && (
                            <Badge variant="outline">
                                {row.auditable_type} #{row.auditable_id}
                            </Badge>
                        )}
                        {row.reason && <span className="text-muted-foreground text-xs">{row.reason}</span>}
                    </div>
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Before / After',
            cell: (row) => (
                <Button variant="outline" size="sm" onClick={() => setSelected(row)}>
                    <Eye /> Rincian
                </Button>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Log Audit Sistem" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Log Audit Sistem (Append-Only)"
                    description="Jejak login, CRUD penting, persetujuan, stok, distribusi, ekspor, backup, dan perubahan pengaturan dengan masking otomatis pada data sensitif."
                    actions={can.export && <ExportButton href={route('audit.export')} query={filters} formats={['xlsx', 'pdf', 'csv']} />}
                />

                <FilterBar
                    search={local.search}
                    searchPlaceholder="Event, alasan, IP, atau model…"
                    onSearch={(search) => {
                        setLocal((prev) => ({ ...prev, search }));
                        apply({ search });
                    }}
                    onReset={reset}
                >
                    <DateRangeFilter
                        label="Periode"
                        value={{ from: local.from || undefined, to: local.to || undefined }}
                        onChange={(range) => setLocal((prev) => ({ ...prev, from: range.from ?? '', to: range.to ?? '' }))}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="au-domain">Domain Event</Label>
                        <NativeSelect
                            id="au-domain"
                            value={local.event}
                            onChange={(e) => {
                                const event = e.target.value;
                                setLocal((prev) => ({ ...prev, event }));
                                apply({ event });
                            }}
                        >
                            <option value="">Semua domain</option>
                            {options.domains.map((d) => (
                                <option key={d.value} value={d.value}>
                                    {d.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="au-user">Pengguna</Label>
                        <NativeSelect
                            id="au-user"
                            value={local.user_id}
                            onChange={(e) => {
                                const user_id = e.target.value;
                                setLocal((prev) => ({ ...prev, user_id }));
                                apply({ user_id });
                            }}
                        >
                            <option value="">Semua pengguna</option>
                            {options.users.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </FilterBar>

                <DataTable columns={columns} data={records} query={{ ...query, ...filters }} emptyTitle="Belum ada catatan audit pada filter ini" />
            </div>

            {selected && (
                <Dialog open onOpenChange={(open) => !open && setSelected(null)}>
                    <DialogContent className="max-w-2xl">
                        <DialogHeader>
                            <DialogTitle className="font-mono text-base">{selected.event}</DialogTitle>
                            <DialogDescription>
                                {selected.user} · {formatDateTime(selected.created_at)} · IP {selected.ip_address ?? '—'}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid max-h-[60vh] gap-4 overflow-y-auto text-xs">
                            {selected.reason && (
                                <div className="rounded-md border p-3">
                                    <strong>Alasan / Keterangan:</strong> {selected.reason}
                                </div>
                            )}
                            {selected.old_values && (
                                <div className="grid gap-1">
                                    <span className="font-semibold">Nilai Sebelum (Before — Masked)</span>
                                    <pre className="bg-muted overflow-x-auto rounded-md p-3">{JSON.stringify(selected.old_values, null, 2)}</pre>
                                </div>
                            )}
                            {selected.new_values && (
                                <div className="grid gap-1">
                                    <span className="font-semibold">Nilai Sesudah (After — Masked)</span>
                                    <pre className="bg-muted overflow-x-auto rounded-md p-3">{JSON.stringify(selected.new_values, null, 2)}</pre>
                                </div>
                            )}
                            {selected.metadata && (
                                <div className="grid gap-1">
                                    <span className="font-semibold">Metadata</span>
                                    <pre className="bg-muted overflow-x-auto rounded-md p-3">{JSON.stringify(selected.metadata, null, 2)}</pre>
                                </div>
                            )}
                        </div>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
