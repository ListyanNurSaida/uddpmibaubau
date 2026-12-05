import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type TariffRow = {
    id: number;
    component_type_id: number;
    component: string;
    amount: number;
    effective_from: string;
    legal_basis: string | null;
    is_active: boolean;
    updater: string | null;
};

interface Props {
    tariffs: TariffRow[];
    components: Array<{ id: number; code: string; name: string }>;
    can: { create: boolean; update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Keuangan', href: '/finance' },
    { title: 'Tarif BPPD Komponen', href: '/finance/tariffs' },
];

export default function FinanceTariffs({ tariffs, components, can }: Props) {
    const [open, setOpen] = useState(false);

    const form = useForm<{
        component_type_id: string;
        amount: string;
        effective_from: string;
        legal_basis: string;
        [key: string]: string;
    }>({
        component_type_id: components[0] ? String(components[0].id) : '',
        amount: '',
        effective_from: new Date().toISOString().slice(0, 10),
        legal_basis: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('finance.tariffs.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset('amount', 'legal_basis');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tarif BPPD Komponen Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Tarif Penggantian Biaya Pengolahan Darah (BPPD)"
                    description="Tetapkan tarif BPPD resmi per komponen darah sesuai ketetapan yang berlaku. Nilai ini dipakai otomatis saat menerbitkan tagihan RS."
                    actions={
                        can.create && (
                            <Button onClick={() => setOpen(true)}>
                                <Plus /> Tetapkan Tarif
                            </Button>
                        )
                    }
                />

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-b bg-slate-50/70 text-left text-xs dark:bg-neutral-900">
                                <th className="px-4 py-3">Komponen Darah</th>
                                <th className="px-4 py-3 text-right">Tarif BPPD (Rp)</th>
                                <th className="px-4 py-3">Berlaku Mulai</th>
                                <th className="px-4 py-3">Dasar Penetapan / SK</th>
                                <th className="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {tariffs.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground px-4 py-8 text-center">
                                        Belum ada tarif BPPD yang ditetapkan.
                                    </td>
                                </tr>
                            ) : (
                                tariffs.map((t) => (
                                    <tr key={t.id} className="border-b last:border-0">
                                        <td className="px-4 py-3 font-medium">{t.component}</td>
                                        <td className="px-4 py-3 text-right font-semibold tabular-nums">{formatCurrency(t.amount)}</td>
                                        <td className="px-4 py-3">{formatDate(t.effective_from)}</td>
                                        <td className="text-muted-foreground px-4 py-3">{t.legal_basis ?? '—'}</td>
                                        <td className="px-4 py-3">
                                            <Badge variant={t.is_active ? 'default' : 'outline'}>{t.is_active ? 'Aktif' : 'Historis'}</Badge>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Tetapkan Tarif BPPD Komponen</DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ft-comp">Komponen Darah *</Label>
                            <NativeSelect
                                id="ft-comp"
                                value={form.data.component_type_id}
                                onChange={(e) => form.setData('component_type_id', e.target.value)}
                            >
                                {components.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.code} — {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.component_type_id} />
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="ft-amt">Nominal Tarif (Rp) *</Label>
                                <Input
                                    id="ft-amt"
                                    type="number"
                                    min={0}
                                    value={form.data.amount}
                                    onChange={(e) => form.setData('amount', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.amount} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="ft-date">Berlaku Mulai *</Label>
                                <Input
                                    id="ft-date"
                                    type="date"
                                    value={form.data.effective_from}
                                    onChange={(e) => form.setData('effective_from', e.target.value)}
                                    required
                                />
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ft-basis">Dasar Penetapan / Nomor SK (opsional)</Label>
                            <Input
                                id="ft-basis"
                                value={form.data.legal_basis}
                                onChange={(e) => form.setData('legal_basis', e.target.value)}
                                placeholder="Misal: SK Pengurus PMI / Permenkes BPPD"
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Simpan Tarif
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
