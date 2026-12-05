import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type AccountRow = {
    id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    bank_name: string | null;
    account_number: string | null;
    opening_balance: number;
    current_balance: number;
    is_active: boolean;
    notes: string | null;
};

interface Props {
    accounts: AccountRow[];
    can: { create: boolean; update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Keuangan', href: '/finance' },
    { title: 'Akun Kas & Bank', href: '/finance/accounts' },
];

export default function FinanceAccounts({ accounts, can }: Props) {
    const [open, setOpen] = useState(false);

    const form = useForm<{
        code: string;
        name: string;
        type: string;
        bank_name: string;
        account_number: string;
        opening_balance: string;
        notes: string;
        [key: string]: string;
    }>({
        code: '',
        name: '',
        type: 'bank',
        bank_name: '',
        account_number: '',
        opening_balance: '0',
        notes: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('finance.accounts.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Akun Kas &amp; Bank" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Master Akun Kas &amp; Rekening Bank"
                    description="Kelola akun kas tunai dan rekening operasional UDD untuk pencatatan mutasi serta penerimaan BPPD."
                    actions={
                        can.create && (
                            <Button onClick={() => setOpen(true)}>
                                <Plus /> Tambah Akun
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {accounts.map((acc) => (
                        <div key={acc.id} className="grid gap-2 rounded-xl border p-5">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <span className="font-mono text-xs font-semibold">{acc.code}</span>
                                    <h3 className="font-semibold">{acc.name}</h3>
                                </div>
                                <Badge variant={acc.is_active ? 'default' : 'outline'}>{acc.is_active ? 'Aktif' : 'Nonaktif'}</Badge>
                            </div>
                            <div className="text-muted-foreground text-xs">
                                {acc.type_label}
                                {acc.bank_name ? ` · ${acc.bank_name}` : ''}
                                {acc.account_number ? ` (${acc.account_number})` : ''}
                            </div>
                            <div className="border-t pt-2">
                                <span className="text-muted-foreground text-xs">Saldo Saat Ini</span>
                                <div className="text-xl font-bold tabular-nums">{formatCurrency(acc.current_balance)}</div>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Tambah Akun Kas / Bank</DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="fa-code">Kode Akun *</Label>
                                <Input
                                    id="fa-code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="KAS-UTAMA"
                                    required
                                />
                                <InputError message={form.errors.code} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="fa-type">Jenis *</Label>
                                <NativeSelect id="fa-type" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                                    <option value="bank">Rekening Bank</option>
                                    <option value="cash">Kas Tunai</option>
                                </NativeSelect>
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="fa-name">Nama Akun *</Label>
                            <Input id="fa-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="fa-bank">Nama Bank (opsional)</Label>
                                <Input id="fa-bank" value={form.data.bank_name} onChange={(e) => form.setData('bank_name', e.target.value)} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="fa-num">No. Rekening (opsional)</Label>
                                <Input
                                    id="fa-num"
                                    value={form.data.account_number}
                                    onChange={(e) => form.setData('account_number', e.target.value)}
                                />
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="fa-open">Saldo Awal (Rp) *</Label>
                            <Input
                                id="fa-open"
                                type="number"
                                min={0}
                                value={form.data.opening_balance}
                                onChange={(e) => form.setData('opening_balance', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.opening_balance} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Simpan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
