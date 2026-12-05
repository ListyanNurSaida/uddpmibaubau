import { Info } from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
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
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, CheckCircle2, CreditCard, LoaderCircle, Printer } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    invoice: {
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
        notes: string | null;
        void_reason: string | null;
        creator: string | null;
        items: Array<{ id: number; description: string; quantity: number; unit_price: number; total_price: number }>;
        payments: Array<{
            id: number;
            payment_number: string;
            payment_date: string;
            account: string;
            amount: number;
            method_label: string;
            reference: string | null;
            recorder: string | null;
        }>;
    };
    options: {
        accounts: Array<{ id: number; code: string; name: string }>;
        methods: Option[];
    };
    can: { issue: boolean; pay: boolean; void: boolean; print: boolean };
}

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    issued: 'info',
    partially_paid: 'warning',
    paid: 'success',
    void: 'danger',
};

export default function FinanceInvoiceShow({ invoice, options, can }: Props) {
    const [payOpen, setPayOpen] = useState(false);
    const [voidOpen, setVoidOpen] = useState(false);
    const [voidReason, setVoidReason] = useState('');

    const payForm = useForm<{
        finance_account_id: string;
        payment_date: string;
        amount: string;
        method: string;
        reference: string;
        notes: string;
        [key: string]: string;
    }>({
        finance_account_id: options.accounts[0] ? String(options.accounts[0].id) : '',
        payment_date: new Date().toISOString().slice(0, 10),
        amount: String(invoice.remaining),
        method: 'transfer',
        reference: '',
        notes: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Tagihan BPPD RS', href: '/finance/invoices' },
        { title: invoice.invoice_number, href: `/finance/invoices/${invoice.id}` },
    ];

    const submitPayment: FormEventHandler = (e) => {
        e.preventDefault();
        payForm.post(route('finance.invoices.pay', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setPayOpen(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Tagihan ${invoice.invoice_number}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={invoice.invoice_number}
                    description={`${invoice.hospital} · Tanggal ${formatDate(invoice.invoice_date)}`}
                    actions={
                        <div className="flex flex-wrap gap-2 print:hidden">
                            <Button variant="outline" asChild>
                                <Link href={route('finance.invoices.index')}>
                                    <ArrowLeft /> Daftar Tagihan
                                </Link>
                            </Button>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()}>
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.issue && (
                                <Button onClick={() => router.post(route('finance.invoices.issue', invoice.id), {}, { preserveScroll: true })}>
                                    <CheckCircle2 /> Terbitkan Tagihan
                                </Button>
                            )}
                            {can.pay && (
                                <Button onClick={() => setPayOpen(true)}>
                                    <CreditCard /> Catat Pembayaran
                                </Button>
                            )}
                            {can.void && (
                                <Button variant="outline" onClick={() => setVoidOpen(true)}>
                                    <Ban /> Batalkan
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="grid gap-4 rounded-xl border p-5 lg:col-span-2">
                        <div className="flex items-center justify-between">
                            <h2 className="font-semibold">Rincian Tagihan BPPD</h2>
                            <StatusBadge label={invoice.status_label} tone={statusTone[invoice.status] ?? 'neutral'} />
                        </div>
                        <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
                            <Info label="Rumah Sakit">{invoice.hospital}</Info>
                            <Info label="Ref. Serah Terima">{invoice.dispatch_number}</Info>
                            <Info label="Jatuh Tempo">{formatDate(invoice.due_date)}</Info>
                            <Info label="Penyusun">{invoice.creator}</Info>
                        </dl>
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-muted-foreground border-b text-left text-xs">
                                    <th className="py-2 pr-3">Uraian</th>
                                    <th className="px-2 py-2 text-right">Qty</th>
                                    <th className="px-2 py-2 text-right">Tarif</th>
                                    <th className="py-2 pl-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                {invoice.items.map((item) => (
                                    <tr key={item.id} className="border-b last:border-0">
                                        <td className="py-2 pr-3">{item.description}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">{item.quantity}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">{formatCurrency(item.unit_price)}</td>
                                        <td className="py-2 pl-2 text-right font-semibold tabular-nums">{formatCurrency(item.total_price)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>

                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Ringkasan Pembayaran</h2>
                        <dl className="grid gap-2">
                            <Info label="Total Tagihan">
                                <span className="text-lg font-bold tabular-nums">{formatCurrency(invoice.subtotal)}</span>
                            </Info>
                            <Info label="Sudah Dibayar">
                                <span className="font-semibold text-emerald-700 tabular-nums">{formatCurrency(invoice.paid_amount)}</span>
                            </Info>
                            <Info label="Sisa Piutang">
                                <span className="text-lg font-bold tabular-nums">{formatCurrency(invoice.remaining)}</span>
                            </Info>
                        </dl>
                        {invoice.payments.length > 0 && (
                            <ul className="grid gap-2 border-t pt-3 text-xs">
                                {invoice.payments.map((pay) => (
                                    <li key={pay.id} className="rounded-md border p-2">
                                        <div className="flex justify-between font-medium">
                                            <span className="font-mono">{pay.payment_number}</span>
                                            <span className="tabular-nums">{formatCurrency(pay.amount)}</span>
                                        </div>
                                        <div className="text-muted-foreground">
                                            {formatDate(pay.payment_date)} · {pay.method_label} · {pay.account}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>

            <Dialog open={payOpen} onOpenChange={setPayOpen}>
                <DialogContent>
                    <form onSubmit={submitPayment} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Catat Pembayaran {invoice.invoice_number}</DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pay-acc">Masuk ke Akun Kas / Bank *</Label>
                            <NativeSelect
                                id="pay-acc"
                                value={payForm.data.finance_account_id}
                                onChange={(e) => payForm.setData('finance_account_id', e.target.value)}
                            >
                                {options.accounts.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.code} — {a.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="pay-date">Tanggal Pembayaran *</Label>
                                <Input
                                    id="pay-date"
                                    type="date"
                                    value={payForm.data.payment_date}
                                    onChange={(e) => payForm.setData('payment_date', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="pay-method">Metode *</Label>
                                <NativeSelect id="pay-method" value={payForm.data.method} onChange={(e) => payForm.setData('method', e.target.value)}>
                                    {options.methods.map((m) => (
                                        <option key={m.value} value={m.value}>
                                            {m.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pay-amt">Nominal (Rp) *</Label>
                            <Input
                                id="pay-amt"
                                type="number"
                                min={1}
                                max={invoice.remaining}
                                value={payForm.data.amount}
                                onChange={(e) => payForm.setData('amount', e.target.value)}
                                required
                            />
                            <InputError message={payForm.errors.amount} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pay-ref">No. Referensi Transfer / Bukti</Label>
                            <Input id="pay-ref" value={payForm.data.reference} onChange={(e) => payForm.setData('reference', e.target.value)} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setPayOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={payForm.processing}>
                                {payForm.processing && <LoaderCircle className="animate-spin" />}
                                Simpan Pembayaran
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={voidOpen} onOpenChange={setVoidOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Batalkan Tagihan {invoice.invoice_number}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="inv-void">Alasan Pembatalan *</Label>
                        <Input id="inv-void" value={voidReason} onChange={(e) => setVoidReason(e.target.value)} required />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setVoidOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={voidReason.trim() === ''}
                            onClick={() =>
                                router.post(
                                    route('finance.invoices.void', invoice.id),
                                    { reason: voidReason },
                                    { preserveScroll: true, onSuccess: () => setVoidOpen(false) },
                                )
                            }
                        >
                            Batalkan Tagihan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
