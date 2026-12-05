import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import DateRangeFilter from '@/components/shared/date-range-filter';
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
import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, FileText, LoaderCircle, Plus, RotateCcw, XCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type TransactionRow = {
    id: number;
    transaction_number: string;
    transaction_date: string;
    account: string;
    type: string;
    type_label: string;
    category: string;
    category_label: string;
    amount: number;
    description: string;
    counterparty: string | null;
    reference_number: string | null;
    has_evidence: boolean;
    status: string;
    status_label: string;
    creator: string | null;
    approver: string | null;
    can_approve: boolean;
    can_reject: boolean;
    can_reverse: boolean;
};

type Filters = {
    from: string;
    to: string;
    finance_account_id: string;
    type: string;
    category: string;
    status: string;
    search: string;
};

interface Props {
    records: Paginated<TransactionRow>;
    query: TableQuery;
    filters: Filters;
    options: {
        accounts: Array<{ id: number; code: string; name: string; current_balance: number }>;
        types: Option[];
        categories: Option[];
        statuses: Option[];
    };
    can: { create: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Keuangan', href: '/finance' },
    { title: 'Kas & Mutasi', href: '/finance/transactions' },
];

const statusTone: Record<string, StatusTone> = {
    pending_approval: 'warning',
    posted: 'success',
    rejected: 'danger',
    reversed: 'neutral',
};

export default function FinanceTransactions({ records, query, filters, options, can }: Props) {
    const [local, setLocal] = useState<Filters>(filters);
    const [createOpen, setCreateOpen] = useState(false);
    const [reasonDialog, setReasonDialog] = useState<{ action: 'reject' | 'reverse'; row: TransactionRow } | null>(null);
    const [reason, setReason] = useState('');

    const form = useForm<{
        finance_account_id: string;
        type: string;
        category: string;
        transaction_date: string;
        amount: string;
        description: string;
        counterparty: string;
        reference_number: string;
        evidence: File | null;
        [key: string]: string | File | null;
    }>({
        finance_account_id: options.accounts[0] ? String(options.accounts[0].id) : '',
        type: 'expense',
        category: 'operational',
        transaction_date: new Date().toISOString().slice(0, 10),
        amount: '',
        description: '',
        counterparty: '',
        reference_number: '',
        evidence: null,
    });

    const apply = (overrides: Partial<Filters> = {}) => {
        router.get(route('finance.transactions.index'), { ...local, ...overrides }, { preserveState: true, replace: true });
    };

    const submitCreate: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('finance.transactions.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset('amount', 'description', 'counterparty', 'reference_number', 'evidence');
            },
        });
    };

    const columns: DataTableColumn<TransactionRow>[] = [
        {
            key: 'transaction_number',
            header: 'Nomor & Tanggal',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span className="font-mono font-medium">{row.transaction_number}</span>
                    <span className="text-muted-foreground">{formatDate(row.transaction_date)}</span>
                    <span className="text-muted-foreground">{row.account}</span>
                </div>
            ),
        },
        {
            key: 'description',
            header: 'Uraian & Pihak Terkait',
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span className="text-sm font-medium">{row.description}</span>
                    <span className="text-muted-foreground">
                        {row.category_label}
                        {row.counterparty ? ` · ${row.counterparty}` : ''}
                        {row.reference_number ? ` · Ref: ${row.reference_number}` : ''}
                    </span>
                    {row.has_evidence && (
                        <a
                            href={route('finance.transactions.evidence', row.id)}
                            target="_blank"
                            rel="noreferrer"
                            className="text-primary inline-flex items-center gap-1 hover:underline"
                        >
                            <FileText className="size-3" /> Bukti transaksi
                        </a>
                    )}
                </div>
            ),
        },
        {
            key: 'amount',
            header: 'Nominal',
            sortable: true,
            cell: (row) => (
                <span className={`font-semibold tabular-nums ${row.type === 'income' ? 'text-emerald-700' : 'text-rose-700'}`}>
                    {row.type === 'income' ? '+' : '-'} {formatCurrency(row.amount)}
                </span>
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
                <div className="flex flex-wrap gap-1.5">
                    {row.can_approve && (
                        <Button size="sm" onClick={() => router.post(route('finance.transactions.approve', row.id), {}, { preserveScroll: true })}>
                            <CheckCircle2 /> Setujui
                        </Button>
                    )}
                    {row.can_reject && (
                        <Button size="sm" variant="outline" onClick={() => setReasonDialog({ action: 'reject', row })}>
                            <XCircle /> Tolak
                        </Button>
                    )}
                    {row.can_reverse && (
                        <Button size="sm" variant="outline" onClick={() => setReasonDialog({ action: 'reverse', row })}>
                            <RotateCcw /> Reversal
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kas &amp; Mutasi Keuangan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Buku Kas &amp; Mutasi Keuangan"
                    description="Pencatatan pemasukan dan pengeluaran UDD. Pengeluaran memerlukan persetujuan four-eyes sebelum memotong saldo."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.export && (
                                <ExportButton href={route('finance.transactions.export')} query={filters} formats={['xlsx', 'pdf', 'csv']} />
                            )}
                            {can.create && (
                                <Button onClick={() => setCreateOpen(true)}>
                                    <Plus /> Catat Mutasi
                                </Button>
                            )}
                        </div>
                    }
                />

                <FilterBar
                    search={local.search}
                    searchPlaceholder="Nomor, uraian, referensi…"
                    onSearch={(search) => {
                        setLocal((prev) => ({ ...prev, search }));
                        apply({ search });
                    }}
                    onReset={() => {
                        const empty = { from: '', to: '', finance_account_id: '', type: '', category: '', status: '', search: '' };
                        setLocal(empty);
                        router.get(route('finance.transactions.index'));
                    }}
                >
                    <DateRangeFilter
                        label="Tanggal"
                        value={{ from: local.from || undefined, to: local.to || undefined }}
                        onChange={(range) => setLocal((prev) => ({ ...prev, from: range.from ?? '', to: range.to ?? '' }))}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="ft-type">Jenis</Label>
                        <NativeSelect
                            id="ft-type"
                            value={local.type}
                            onChange={(e) => {
                                setLocal((prev) => ({ ...prev, type: e.target.value }));
                                apply({ type: e.target.value });
                            }}
                        >
                            <option value="">Semua</option>
                            {options.types.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ft-st">Status</Label>
                        <NativeSelect
                            id="ft-st"
                            value={local.status}
                            onChange={(e) => {
                                setLocal((prev) => ({ ...prev, status: e.target.value }));
                                apply({ status: e.target.value });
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

                <DataTable columns={columns} data={records} query={{ ...query, ...filters }} emptyTitle="Belum ada transaksi keuangan" />
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <form onSubmit={submitCreate} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Catat Transaksi Kas / Bank</DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-acc">Akun Kas / Bank *</Label>
                                <NativeSelect
                                    id="tr-acc"
                                    value={form.data.finance_account_id}
                                    onChange={(e) => form.setData('finance_account_id', e.target.value)}
                                >
                                    {options.accounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.code} — {a.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-type">Jenis *</Label>
                                <NativeSelect id="tr-type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                                    {options.types.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-cat">Kategori *</Label>
                                <NativeSelect id="tr-cat" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                                    {options.categories.map((c) => (
                                        <option key={c.value} value={c.value}>
                                            {c.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-date">Tanggal *</Label>
                                <Input
                                    id="tr-date"
                                    type="date"
                                    value={form.data.transaction_date}
                                    onChange={(e) => form.setData('transaction_date', e.target.value)}
                                    required
                                />
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tr-amt">Nominal (Rp) *</Label>
                            <Input
                                id="tr-amt"
                                type="number"
                                min={1}
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tr-desc">Uraian *</Label>
                            <Input
                                id="tr-desc"
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.description} />
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-cp">Vendor / Pihak Terkait</Label>
                                <Input id="tr-cp" value={form.data.counterparty} onChange={(e) => form.setData('counterparty', e.target.value)} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tr-ref">No. Referensi / Nota</Label>
                                <Input
                                    id="tr-ref"
                                    value={form.data.reference_number}
                                    onChange={(e) => form.setData('reference_number', e.target.value)}
                                />
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tr-ev">Bukti Kuitansi / Nota (PDF/JPG/PNG, opsional)</Label>
                            <Input
                                id="tr-ev"
                                type="file"
                                accept=".pdf,image/png,image/jpeg"
                                onChange={(e) => form.setData('evidence', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.evidence || form.errors.file} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Simpan Transaksi
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {reasonDialog && (
                <Dialog open onOpenChange={(open) => !open && setReasonDialog(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {reasonDialog.action === 'reject' ? 'Tolak Transaksi' : 'Reversal Transaksi Terposting'} (
                                {reasonDialog.row.transaction_number})
                            </DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tr-reason">Alasan Wajib *</Label>
                            <Input id="tr-reason" value={reason} onChange={(e) => setReason(e.target.value)} required />
                        </div>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setReasonDialog(null)}>
                                Batal
                            </Button>
                            <Button
                                disabled={reason.trim() === ''}
                                onClick={() => {
                                    const routeName =
                                        reasonDialog.action === 'reject' ? 'finance.transactions.reject' : 'finance.transactions.reverse';
                                    router.post(
                                        route(routeName, reasonDialog.row.id),
                                        { reason },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                setReasonDialog(null);
                                                setReason('');
                                            },
                                        },
                                    );
                                }}
                            >
                                Konfirmasi
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
