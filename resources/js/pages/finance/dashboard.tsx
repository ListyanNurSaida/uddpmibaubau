import DateRangeFilter from '@/components/shared/date-range-filter';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Building2, FileText, Landmark, Scale } from 'lucide-react';
import { useState } from 'react';

interface Props {
    filters: { from: string; to: string };
    summary: {
        total_balance: number;
        income: number;
        expense: number;
        net_cashflow: number;
        receivables: number;
        pending_approvals: number;
    };
    accounts: Array<{ id: number; code: string; name: string; type_label: string; current_balance: number; is_active: boolean }>;
    receivables: Array<{
        id: number;
        invoice_number: string;
        hospital: string;
        due_date: string | null;
        remaining: number;
        status: string;
        status_label: string;
    }>;
    recentTransactions: Array<{
        id: number;
        transaction_number: string;
        transaction_date: string;
        account: string;
        type: string;
        type_label: string;
        category_label: string;
        amount: number;
        description: string;
        status: string;
        status_label: string;
    }>;
    procurements: Array<{
        id: number;
        number: string;
        type_label: string;
        document_date: string | null;
        vendor: string;
        total_amount: number;
        status: string;
    }>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Ringkasan Keuangan', href: '/finance' }];

const trxTone: Record<string, StatusTone> = {
    pending_approval: 'warning',
    posted: 'success',
    rejected: 'danger',
    reversed: 'neutral',
};

export default function FinanceDashboard({ filters, summary, accounts, receivables, recentTransactions, procurements }: Props) {
    const [range, setRange] = useState(filters);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ringkasan Keuangan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Keuangan UDD PMI"
                    description="Saldo kas/bank, arus pemasukan & pengeluaran, piutang BPPD rumah sakit, serta referensi pengadaan logistik."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('finance.transactions.index')}>
                                    <Scale /> Kas &amp; Mutasi
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('finance.invoices.index')}>
                                    <FileText /> Tagihan BPPD RS
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('finance.dashboard'), range, { preserveState: true, replace: true });
                    }}
                >
                    <DateRangeFilter
                        label="Periode arus kas"
                        value={{ from: range.from || undefined, to: range.to || undefined }}
                        onChange={(next) => setRange({ from: next.from ?? '', to: next.to ?? '' })}
                    />
                    <Button type="submit">Terapkan</Button>
                </form>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Total Saldo Kas &amp; Bank</span>
                        <span className="text-xl font-bold tabular-nums">{formatCurrency(summary.total_balance)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Pemasukan Periode</span>
                        <span className="text-xl font-bold text-emerald-700 tabular-nums">{formatCurrency(summary.income)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Pengeluaran Periode</span>
                        <span className="text-xl font-bold text-rose-700 tabular-nums">{formatCurrency(summary.expense)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Piutang BPPD RS</span>
                        <span className="text-xl font-bold tabular-nums">{formatCurrency(summary.receivables)}</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Menunggu Persetujuan</span>
                        <span className="text-xl font-bold tabular-nums">{summary.pending_approvals} transaksi</span>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <h2 className="flex items-center gap-2 font-semibold">
                                <Landmark className="size-4" /> Saldo Akun Kas &amp; Bank
                            </h2>
                            <Link
                                href={route('finance.accounts.index')}
                                className="text-primary inline-flex items-center gap-1 text-xs hover:underline"
                            >
                                Kelola <ArrowRight className="size-3" />
                            </Link>
                        </div>
                        {accounts.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada akun kas atau bank terdaftar.</p>
                        ) : (
                            <ul className="grid gap-2 text-sm">
                                {accounts.map((acc) => (
                                    <li key={acc.id} className="flex items-center justify-between rounded-lg border p-3">
                                        <div>
                                            <div className="font-medium">
                                                {acc.code} — {acc.name}
                                            </div>
                                            <div className="text-muted-foreground text-xs">{acc.type_label}</div>
                                        </div>
                                        <div className="text-right">
                                            <div className="font-semibold tabular-nums">{formatCurrency(acc.current_balance)}</div>
                                            {!acc.is_active && <Badge variant="outline">Nonaktif</Badge>}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <h2 className="flex items-center gap-2 font-semibold">
                                <Building2 className="size-4" /> Piutang BPPD Rumah Sakit Terbuka
                            </h2>
                            <Link
                                href={route('finance.invoices.index')}
                                className="text-primary inline-flex items-center gap-1 text-xs hover:underline"
                            >
                                Semua Tagihan <ArrowRight className="size-3" />
                            </Link>
                        </div>
                        {receivables.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Tidak ada tagihan BPPD rumah sakit yang belum lunas.</p>
                        ) : (
                            <ul className="grid gap-2 text-sm">
                                {receivables.map((inv) => (
                                    <li key={inv.id} className="flex items-center justify-between rounded-lg border p-3">
                                        <div>
                                            <Link href={route('finance.invoices.show', inv.id)} className="font-mono font-medium hover:underline">
                                                {inv.invoice_number}
                                            </Link>
                                            <div className="text-muted-foreground text-xs">
                                                {inv.hospital} · Tempo {formatDate(inv.due_date)}
                                            </div>
                                        </div>
                                        <div className="text-right">
                                            <div className="font-semibold tabular-nums">{formatCurrency(inv.remaining)}</div>
                                            <span className="text-muted-foreground text-xs">{inv.status_label}</span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Mutasi Kas Terbaru</h2>
                        {recentTransactions.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada transaksi kas.</p>
                        ) : (
                            <ul className="grid gap-2 text-xs">
                                {recentTransactions.map((trx) => (
                                    <li key={trx.id} className="flex items-center justify-between gap-2 border-b pb-2 last:border-0">
                                        <div>
                                            <div className="font-medium">
                                                {trx.transaction_number} · {trx.description}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {formatDate(trx.transaction_date)} · {trx.account} · {trx.category_label}
                                            </div>
                                        </div>
                                        <div className="text-right">
                                            <div
                                                className={`font-semibold tabular-nums ${trx.type === 'income' ? 'text-emerald-700' : 'text-rose-700'}`}
                                            >
                                                {trx.type === 'income' ? '+' : '-'} {formatCurrency(trx.amount)}
                                            </div>
                                            <StatusBadge label={trx.status_label} tone={trxTone[trx.status] ?? 'neutral'} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Referensi Pengadaan Logistik Disetujui/Diterima</h2>
                        {procurements.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada PO / penerimaan logistik.</p>
                        ) : (
                            <ul className="grid gap-2 text-xs">
                                {procurements.map((doc) => (
                                    <li key={doc.id} className="flex items-center justify-between gap-2 border-b pb-2 last:border-0">
                                        <div>
                                            <div className="font-mono font-medium">{doc.number}</div>
                                            <div className="text-muted-foreground">
                                                {doc.type_label} · {doc.vendor} · {formatDate(doc.document_date)}
                                            </div>
                                        </div>
                                        <div className="font-semibold tabular-nums">{formatCurrency(doc.total_amount)}</div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
