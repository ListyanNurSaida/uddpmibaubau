import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: number;
    occurred_at: string;
    type_label: string;
    component_id: number;
    component_number: string;
    blood_group: string | null;
    in: number;
    out: number;
    balance: number;
    note: string;
    performer: string | null;
}

interface Props {
    filters: { component_type_id: number | null; abo: string | null; rh: string | null; from: string; to: string; include_status: boolean };
    types: Array<{ id: number; code: string; name: string }>;
    abo: string[];
    rh: Array<{ value: string; label: string }>;
    opening: number;
    rows: Row[];
    closing: number;
    truncated: boolean;
    can: { export: boolean; print: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok Darah', href: '/stock' },
    { title: 'Kartu Stok', href: '/stock/card' },
];

export default function StockCard({ filters, types, abo, rh, opening, rows, closing, truncated, can }: Props) {
    const [form, setForm] = useState({
        component_type_id: String(filters.component_type_id ?? ''),
        abo: filters.abo ?? '',
        rh: filters.rh ?? '',
        from: filters.from,
        to: filters.to,
        include_status: filters.include_status ? '1' : '',
    });
    const type = types.find((item) => item.id === filters.component_type_id);
    const totalIn = rows.reduce((sum, row) => sum + row.in, 0);
    const totalOut = rows.reduce((sum, row) => sum + row.out, 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kartu Stok" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Kartu Stok Darah"
                    description="Saldo = kantong yang secara fisik berada di UDD (termasuk karantina, tidak layak, kedaluwarsa yang belum dimusnahkan)."
                    actions={
                        <>
                            {can.print && (
                                <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                                    <Printer /> Cetak
                                </Button>
                            )}
                            {can.export && filters.component_type_id && (
                                <Button variant="outline" asChild className="print:hidden">
                                    <a href={`${route('stock.card.export')}?${new URLSearchParams(form).toString()}`}>
                                        <Download /> Ekspor CSV
                                    </a>
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 print:hidden">
                    <div className="grid gap-1.5">
                        <Label htmlFor="k-type">Komponen</Label>
                        <NativeSelect
                            id="k-type"
                            value={form.component_type_id}
                            onChange={(e) => setForm({ ...form, component_type_id: e.target.value })}
                        >
                            {types.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.code} — {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="k-abo">ABO</Label>
                        <NativeSelect id="k-abo" value={form.abo} onChange={(e) => setForm({ ...form, abo: e.target.value })}>
                            <option value="">Semua</option>
                            {abo.map((item) => (
                                <option key={item} value={item}>
                                    {item}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="k-rh">Rh</Label>
                        <NativeSelect id="k-rh" value={form.rh} onChange={(e) => setForm({ ...form, rh: e.target.value })}>
                            <option value="">Semua</option>
                            {rh.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="k-from">Dari</Label>
                        <Input id="k-from" type="date" value={form.from} onChange={(e) => setForm({ ...form, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="k-to">Sampai</Label>
                        <Input id="k-to" type="date" value={form.to} onChange={(e) => setForm({ ...form, to: e.target.value })} />
                    </div>
                    <label className="flex items-center gap-2 pb-2 text-sm">
                        <Checkbox
                            checked={form.include_status === '1'}
                            onCheckedChange={(checked) => setForm({ ...form, include_status: checked === true ? '1' : '' })}
                        />
                        Tampilkan perubahan status (±0)
                    </label>
                    <Button onClick={() => router.get(route('stock.card'), form, { preserveState: true })}>Tampilkan</Button>
                </div>

                <div className="hidden print:block">
                    <p className="font-semibold">
                        Kartu stok {type?.code} — {type?.name} · Gol. {filters.abo ?? 'semua'}
                        {filters.rh ? (filters.rh === 'POS' ? '+' : '−') : ''} · {formatDate(filters.from)} s.d. {formatDate(filters.to)}
                    </p>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2 font-medium">Waktu</th>
                                <th className="px-3 py-2 font-medium">Transaksi</th>
                                <th className="px-3 py-2 font-medium">No. Produk</th>
                                <th className="px-3 py-2 text-right font-medium">Masuk</th>
                                <th className="px-3 py-2 text-right font-medium">Keluar</th>
                                <th className="px-3 py-2 text-right font-medium">Saldo</th>
                                <th className="px-3 py-2 font-medium">Keterangan</th>
                                <th className="px-3 py-2 font-medium">Petugas</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            <tr className="bg-muted/30">
                                <td className="px-3 py-2" colSpan={5}>
                                    Saldo awal per {formatDate(filters.from)}
                                </td>
                                <td className="px-3 py-2 text-right font-semibold tabular-nums">{opening}</td>
                                <td colSpan={2} />
                            </tr>
                            {rows.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-3 py-2 whitespace-nowrap">{formatDateTime(row.occurred_at)}</td>
                                    <td className="px-3 py-2">{row.type_label}</td>
                                    <td className="px-3 py-2">
                                        <Link href={route('stock.components.show', row.component_id)} className="font-mono text-xs hover:underline">
                                            {row.component_number}
                                        </Link>
                                        {!filters.abo && row.blood_group && (
                                            <span className="text-muted-foreground ml-1 text-xs">{row.blood_group}</span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">{row.in || ''}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{row.out || ''}</td>
                                    <td className="px-3 py-2 text-right font-medium tabular-nums">{row.balance}</td>
                                    <td className="text-muted-foreground px-3 py-2 text-xs">{row.note}</td>
                                    <td className="px-3 py-2 text-xs">{row.performer ?? 'Sistem'}</td>
                                </tr>
                            ))}
                            <tr className="bg-muted/30 font-semibold">
                                <td className="px-3 py-2" colSpan={3}>
                                    Saldo akhir per {formatDate(filters.to)}
                                </td>
                                <td className="px-3 py-2 text-right tabular-nums">{totalIn}</td>
                                <td className="px-3 py-2 text-right tabular-nums">{totalOut}</td>
                                <td className="px-3 py-2 text-right tabular-nums">{closing}</td>
                                <td colSpan={2} />
                            </tr>
                        </tbody>
                    </table>
                </div>
                {truncated && (
                    <p className="text-muted-foreground text-xs">
                        Menampilkan 500 transaksi pertama. Persempit periode atau gunakan ekspor CSV untuk data lengkap.
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
