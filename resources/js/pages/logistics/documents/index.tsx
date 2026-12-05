import { type DocumentRow, DocumentStatusBadge, type Option } from '@/components/logistics/logistics-ui';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus, Siren } from 'lucide-react';
import { useState } from 'react';

interface Props {
    records: Paginated<DocumentRow>;
    type: string | null;
    tabs: Array<{ key: string; label: string; pending: number }>;
    query: TableQuery;
    options: { statuses: Record<string, string>; warehouses: Option[] };
    can: { create: boolean; emergency: boolean; export: boolean; view_all: boolean };
}

const descriptions: Record<string, string> = {
    purchase_request: 'Permintaan pengadaan diajukan petugas dan disetujui pejabat lain sebelum dibuatkan PO.',
    purchase_order: 'PO dicatat dengan vendor, harga, dan pajak. Penerimaan barang mengacu ke PO.',
    goods_receipt: 'Barang datang masuk status pemeriksaan (karantina); hanya jumlah yang lolos pemeriksaan menambah stok.',
    issue_request: 'Semua pegawai dapat meminta barang. Setelah disetujui, gudang mengeluarkan barang dan penerima mengonfirmasi.',
    transfer: 'Pindah barang antar-gudang dengan batch yang sama.',
    vendor_return: 'Barang dikembalikan ke vendor (mengurangi stok).',
    unit_return: 'Barang dikembalikan unit ke gudang (menambah stok).',
    writeoff: 'Barang rusak, hilang, atau kedaluwarsa dikeluarkan dari stok setelah disahkan pejabat lain.',
    opname: 'Selama opname gudang dibekukan; selisih diposting setelah disahkan.',
};

const createLabels: Record<string, string> = {
    purchase_request: 'Ajukan pengadaan',
    purchase_order: 'Buat PO',
    goods_receipt: 'Terima barang',
    issue_request: 'Minta barang',
    transfer: 'Transfer barang',
    vendor_return: 'Retur ke vendor',
    unit_return: 'Terima retur unit',
    writeoff: 'Laporkan barang rusak/hilang',
    opname: 'Mulai opname',
};

export default function DocumentIndex({ records, type, tabs, query, options, can }: Props) {
    const current = tabs.find((tab) => tab.key === type);
    const [filters, setFilters] = useState({
        status: String(query.status ?? ''),
        warehouse_id: String(query.warehouse_id ?? ''),
        from: String(query.from ?? ''),
        to: String(query.to ?? ''),
        mine: query.mine === '1' || query.mine === 1 ? '1' : '',
    });
    const breadcrumbs: BreadcrumbItem[] = [{ title: current?.label ?? 'Dokumen Logistik', href: route('logistics.documents.index', { type }) }];
    const apply = (search = String(query.search ?? '')) =>
        router.get(route('logistics.documents.index'), { ...filters, type, search, page: 1 }, { preserveState: true, replace: true });
    const exportUrl = `${route('logistics.documents.export')}?${new URLSearchParams({ type: type ?? '', search: String(query.search ?? ''), ...filters }).toString()}`;

    const columns: DataTableColumn<DocumentRow>[] = [
        {
            key: 'number',
            header: 'Nomor',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={route('logistics.documents.show', row.id)} className="font-mono text-xs font-semibold hover:underline">
                        {row.number}
                    </Link>
                    <span className="text-muted-foreground text-xs">{formatDate(row.document_date)}</span>
                </div>
            ),
        },
        {
            key: 'purpose',
            header: 'Keterangan',
            cell: (row) => (
                <div className="grid max-w-md gap-0.5 text-sm">
                    <span className="flex flex-wrap items-center gap-1.5">
                        {row.emergency && <span className="rounded bg-red-100 px-1 text-[11px] font-semibold text-red-800">Darurat</span>}
                        {row.purpose ?? row.vendor ?? '—'}
                    </span>
                    <span className="text-muted-foreground text-xs">
                        {[
                            row.vendor && row.purpose ? row.vendor : null,
                            row.work_unit,
                            row.requester,
                            row.warehouse,
                            row.target_warehouse && `→ ${row.target_warehouse}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                </div>
            ),
        },
        { key: 'lines_count', header: 'Barang', cell: (row) => <span className="text-sm">{row.lines_count} baris</span> },
        ...(type && ['purchase_request', 'purchase_order', 'goods_receipt'].includes(type)
            ? [
                  {
                      key: 'total_amount',
                      header: 'Nilai',
                      cell: (row: DocumentRow) => (
                          <span className="text-sm">{row.total_amount ? formatCurrency(Number(row.total_amount)) : '—'}</span>
                      ),
                  },
              ]
            : []),
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <DocumentStatusBadge label={row.status_label} tone={row.status_tone} emergencyPending={row.emergency_pending} />
                    {row.receipt_result_label && <span className="text-muted-foreground text-xs">{row.receipt_result_label}</span>}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={current?.label ?? 'Dokumen Logistik'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={current?.label ?? 'Dokumen Logistik'}
                    description={type ? descriptions[type] : undefined}
                    actions={
                        <>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href={exportUrl}>
                                        <Download /> Register CSV
                                    </a>
                                </Button>
                            )}
                            {can.emergency && (
                                <Button variant="outline" asChild>
                                    <Link href={route('logistics.documents.create', { type, emergency: 1 })}>
                                        <Siren /> Pengeluaran darurat
                                    </Link>
                                </Button>
                            )}
                            {can.create && type && (
                                <Button asChild>
                                    <Link href={route('logistics.documents.create', { type })}>
                                        <Plus /> {createLabels[type]}
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                {tabs.length > 1 && (
                    <nav className="flex flex-wrap gap-1 border-b" aria-label="Jenis dokumen">
                        {tabs.map((tab) => (
                            <Link
                                key={tab.key}
                                href={route('logistics.documents.index', { type: tab.key })}
                                className={cn(
                                    '-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
                                    type === tab.key
                                        ? 'border-primary text-foreground'
                                        : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                {tab.label}
                                {tab.pending > 0 && (
                                    <span className="bg-primary text-primary-foreground rounded-full px-1.5 text-xs">{tab.pending}</span>
                                )}
                            </Link>
                        ))}
                    </nav>
                )}
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Nomor, keperluan, barang…"
                    onSearch={apply}
                    onReset={() => router.get(route('logistics.documents.index'), { type })}
                >
                    <div className="grid gap-1.5 md:w-44">
                        <Label htmlFor="d-status">Status</Label>
                        <NativeSelect id="d-status" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                            <option value="">Semua</option>
                            {Object.entries(options.statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {can.view_all && (
                        <div className="grid gap-1.5 md:w-44">
                            <Label htmlFor="d-wh">Gudang</Label>
                            <NativeSelect
                                id="d-wh"
                                value={filters.warehouse_id}
                                onChange={(e) => setFilters({ ...filters, warehouse_id: e.target.value })}
                            >
                                <option value="">Semua</option>
                                {options.warehouses.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <DateRangeFilter
                        label="Tanggal"
                        value={{ from: filters.from || undefined, to: filters.to || undefined }}
                        onChange={(range) => setFilters({ ...filters, from: range.from ?? '', to: range.to ?? '' })}
                    />
                    {can.view_all && (
                        <label className="flex h-9 items-center gap-2 text-sm">
                            <Checkbox
                                checked={filters.mine === '1'}
                                onCheckedChange={(checked) => setFilters({ ...filters, mine: checked === true ? '1' : '' })}
                            />
                            Hanya milik saya
                        </label>
                    )}
                </FilterBar>
                {!can.view_all && type === 'issue_request' && (
                    <p className="text-muted-foreground text-sm">Menampilkan permintaan barang yang Anda ajukan.</p>
                )}
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada dokumen" />
            </div>
        </AppLayout>
    );
}
