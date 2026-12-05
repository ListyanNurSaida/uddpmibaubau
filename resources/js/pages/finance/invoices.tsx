import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import ExportButton from '@/components/shared/export-button';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Option } from '@/types/distribution';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Eye, LoaderCircle, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type InvoiceRow = {
    id: number;
    invoice_number: string;
    hospital: string;
    dispatch_number: string | null;
    invoice_date: string;
    due_date: string | null;
    subtotal: number;
    paid_amount: number;
    remaining: number;
    status: string;
    status_label: string;
};

interface Props {
    records: Paginated<InvoiceRow>;
    query: TableQuery;
    filters: { status: string; hospital_id: string; search: string };
    options: {
        hospitals: Array<{ id: number; name: string }>;
        components: Array<{ id: number; code: string; name: string }>;
        tariffs: Record<string, number>;
        unbilled_dispatches: Array<{ id: number; hospital_id: number; label: string }>;
        statuses: Option[];
    };
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Keuangan', href: '/finance' },
    { title: 'Tagihan BPPD RS', href: '/finance/invoices' },
];

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    issued: 'info',
    partially_paid: 'warning',
    paid: 'success',
    void: 'danger',
};

export default function FinanceInvoices({ records, query, filters, options, can }: Props) {
    const [open, setOpen] = useState(false);
    const [status, setStatus] = useState(filters.status);

    const firstComp = options.components[0];
    const form = useForm<{
        hospital_id: string;
        blood_dispatch_id: string;
        invoice_date: string;
        due_date: string;
        notes: string;
        item_description: string;
        item_component_type_id: string;
        item_quantity: string;
        item_unit_price: string;
        [key: string]: string;
    }>({
        hospital_id: options.hospitals[0] ? String(options.hospitals[0].id) : '',
        blood_dispatch_id: '',
        invoice_date: new Date().toISOString().slice(0, 10),
        due_date: new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10),
        notes: '',
        item_component_type_id: firstComp ? String(firstComp.id) : '',
        item_description: firstComp ? `Penggantian BPPD ${firstComp.code}` : 'Penggantian BPPD Darah',
        item_quantity: '1',
        item_unit_price: firstComp && options.tariffs[String(firstComp.id)] ? String(options.tariffs[String(firstComp.id)]) : '0',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(
            route('finance.invoices.store'),
            {
                hospital_id: Number(form.data.hospital_id),
                blood_dispatch_id: form.data.blood_dispatch_id ? Number(form.data.blood_dispatch_id) : null,
                invoice_date: form.data.invoice_date,
                due_date: form.data.due_date || null,
                notes: form.data.notes || null,
                items: form.data.blood_dispatch_id
                    ? []
                    : [
                          {
                              component_type_id: form.data.item_component_type_id ? Number(form.data.item_component_type_id) : null,
                              description: form.data.item_description,
                              quantity: Number(form.data.item_quantity),
                              unit_price: Number(form.data.item_unit_price),
                          },
                      ],
            },
            {
                preserveScroll: true,
                onSuccess: () => setOpen(false),
            },
        );
    };

    const columns: DataTableColumn<InvoiceRow>[] = [
        {
            key: 'invoice_number',
            header: 'No. Tagihan & RS',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <Link href={route('finance.invoices.show', row.id)} className="text-primary font-mono font-medium hover:underline">
                        {row.invoice_number}
                    </Link>
                    <span className="text-sm font-medium">{row.hospital}</span>
                    {row.dispatch_number && <span className="text-muted-foreground font-mono">Serah terima: {row.dispatch_number}</span>}
                </div>
            ),
        },
        {
            key: 'invoice_date',
            header: 'Tanggal / Tempo',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span>{formatDate(row.invoice_date)}</span>
                    <span className="text-muted-foreground">Tempo: {formatDate(row.due_date)}</span>
                </div>
            ),
        },
        {
            key: 'subtotal',
            header: 'Total & Sisa Piutang',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs tabular-nums">
                    <span className="font-semibold">{formatCurrency(row.subtotal)}</span>
                    <span className="text-muted-foreground">Sisa: {formatCurrency(row.remaining)}</span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            sortable: true,
            cell: (row) => <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />,
        },
        {
            key: 'actions',
            header: 'Aksi',
            cell: (row) => (
                <Button variant="outline" size="sm" asChild>
                    <Link href={route('finance.invoices.show', row.id)}>
                        <Eye /> Rincian
                    </Link>
                </Button>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tagihan BPPD Rumah Sakit" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Tagihan BPPD Rumah Sakit"
                    description="Kelola penagihan BPPD dari pengiriman darah atau tagihan manual beserta penerimaan pembayarannya."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.export && <ExportButton href={route('finance.invoices.export')} query={filters} formats={['xlsx', 'pdf', 'csv']} />}
                            {can.create && (
                                <Button onClick={() => setOpen(true)}>
                                    <Plus /> Buat Tagihan
                                </Button>
                            )}
                        </div>
                    }
                />

                <FilterBar
                    search={filters.search}
                    searchPlaceholder="Nomor tagihan atau catatan…"
                    onSearch={(search) =>
                        router.get(route('finance.invoices.index'), { ...filters, status, search }, { preserveState: true, replace: true })
                    }
                    onReset={() => {
                        setStatus('');
                        router.get(route('finance.invoices.index'));
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="inv-st">Status</Label>
                        <NativeSelect
                            id="inv-st"
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                router.get(
                                    route('finance.invoices.index'),
                                    { ...filters, status: e.target.value },
                                    { preserveState: true, replace: true },
                                );
                            }}
                        >
                            <option value="">Semua</option>
                            {options.statuses.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </FilterBar>

                <DataTable columns={columns} data={records} query={{ ...query, ...filters }} emptyTitle="Belum ada tagihan BPPD rumah sakit" />
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Buat Tagihan BPPD Rumah Sakit</DialogTitle>
                        </DialogHeader>
                        {options.unbilled_dispatches.length > 0 && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="inv-disp">Tarik dari Serah Terima Darah (opsional)</Label>
                                <NativeSelect
                                    id="inv-disp"
                                    value={form.data.blood_dispatch_id}
                                    onChange={(e) => {
                                        const val = e.target.value;
                                        form.setData('blood_dispatch_id', val);
                                        const found = options.unbilled_dispatches.find((d) => String(d.id) === val);
                                        if (found?.hospital_id) {
                                            form.setData('hospital_id', String(found.hospital_id));
                                        }
                                    }}
                                >
                                    <option value="">Input Rincian Manual</option>
                                    {options.unbilled_dispatches.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <InputError message={form.errors.blood_dispatch_id} />
                            </div>
                        )}
                        <div className="grid gap-1.5">
                            <Label htmlFor="inv-hosp">Rumah Sakit *</Label>
                            <NativeSelect id="inv-hosp" value={form.data.hospital_id} onChange={(e) => form.setData('hospital_id', e.target.value)}>
                                {options.hospitals.map((h) => (
                                    <option key={h.id} value={h.id}>
                                        {h.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="inv-date">Tanggal Tagihan *</Label>
                                <Input
                                    id="inv-date"
                                    type="date"
                                    value={form.data.invoice_date}
                                    onChange={(e) => form.setData('invoice_date', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="inv-due">Jatuh Tempo</Label>
                                <Input
                                    id="inv-due"
                                    type="date"
                                    value={form.data.due_date}
                                    onChange={(e) => form.setData('due_date', e.target.value)}
                                />
                            </div>
                        </div>

                        {form.data.blood_dispatch_id === '' && (
                            <div className="grid gap-3 rounded-lg border p-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="inv-desc">Uraian Komponen *</Label>
                                    <Input
                                        id="inv-desc"
                                        value={form.data.item_description}
                                        onChange={(e) => form.setData('item_description', e.target.value)}
                                        required
                                    />
                                </div>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="inv-qty">Jumlah Kantong *</Label>
                                        <Input
                                            id="inv-qty"
                                            type="number"
                                            min={1}
                                            value={form.data.item_quantity}
                                            onChange={(e) => form.setData('item_quantity', e.target.value)}
                                            required
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="inv-price">Tarif Satuan (Rp) *</Label>
                                        <Input
                                            id="inv-price"
                                            type="number"
                                            min={0}
                                            value={form.data.item_unit_price}
                                            onChange={(e) => form.setData('item_unit_price', e.target.value)}
                                            required
                                        />
                                    </div>
                                </div>
                            </div>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Simpan Tagihan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
