import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ExternalLink, LoaderCircle, Plus, RefreshCw, RotateCcw, Save } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface StockRow {
    id: number;
    code: string;
    name: string;
    show_public: boolean;
    A: number;
    B: number;
    O: number;
    AB: number;
    auto_A: number;
    auto_B: number;
    auto_O: number;
    auto_AB: number;
}

interface Props {
    stockRows: StockRow[];
    manualEnabled: boolean;
    updatedAt: string | null;
    can: {
        editPublicStock: boolean;
        manageComponents: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

export default function Dashboard({ stockRows, manualEnabled, updatedAt, can }: Props) {
    const [addingComponent, setAddingComponent] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        rows: stockRows.map((row) => ({
            id: row.id,
            show_public: row.show_public,
            A: row.A,
            B: row.B,
            O: row.O,
            AB: row.AB,
        })),
    });

    useEffect(() => {
        setData(
            'rows',
            stockRows.map((row) => ({
                id: row.id,
                show_public: row.show_public,
                A: row.A,
                B: row.B,
                O: row.O,
                AB: row.AB,
            })),
        );
    }, [stockRows, setData]);

    const rowMap = new Map(stockRows.map((row) => [row.id, row]));

    const updateRow = (index: number, patch: Partial<{ show_public: boolean; A: number; B: number; O: number; AB: number }>) => {
        setData(
            'rows',
            data.rows.map((item, i) => (i === index ? { ...item, ...patch } : item)),
        );
    };

    const fillFromAuto = () => {
        setData(
            'rows',
            data.rows.map((item) => {
                const meta = rowMap.get(item.id);
                if (!meta) {
                    return item;
                }
                return {
                    ...item,
                    A: meta.auto_A,
                    B: meta.auto_B,
                    O: meta.auto_O,
                    AB: meta.auto_AB,
                };
            }),
        );
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('dashboard.public-stock.update'), { preserveScroll: true });
    };

    const publicRows = data.rows.filter((row) => row.show_public);
    const totalByAbo = {
        A: publicRows.reduce((sum, row) => sum + Number(row.A || 0), 0),
        B: publicRows.reduce((sum, row) => sum + Number(row.B || 0), 0),
        O: publicRows.reduce((sum, row) => sum + Number(row.O || 0), 0),
        AB: publicRows.reduce((sum, row) => sum + Number(row.AB || 0), 0),
    };
    const grandTotal = totalByAbo.A + totalByAbo.B + totalByAbo.O + totalByAbo.AB;
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const firstError = Object.values(errors)[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard UDD"
                    description="Kelola jenis komponen tersedia dan jumlah stok darah yang ditampilkan pada halaman utama & halaman Detail Stok Publik."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <a href={route('public.stock')} target="_blank" rel="noopener">
                                    <ExternalLink /> Lihat Halaman Publik
                                </a>
                            </Button>
                            {can.manageComponents && (
                                <Button variant="outline" onClick={() => setAddingComponent(true)}>
                                    <Plus /> Tambah Jenis Komponen
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    {(['A', 'B', 'O', 'AB'] as const).map((abo) => (
                        <div key={abo} className="bg-card rounded-xl border p-4">
                            <p className="text-muted-foreground text-xs font-medium uppercase">Golongan {abo}</p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">{totalByAbo[abo].toLocaleString('id-ID')}</p>
                            <p className="text-muted-foreground text-xs">kantong tampil</p>
                        </div>
                    ))}
                    <div className="bg-card col-span-2 rounded-xl border p-4 sm:col-span-1">
                        <p className="text-muted-foreground text-xs font-medium uppercase">Total Publik</p>
                        <p className="text-primary mt-1 text-2xl font-bold tabular-nums">{grandTotal.toLocaleString('id-ID')}</p>
                        <p className="text-muted-foreground text-xs">{publicRows.length} komponen tampil</p>
                    </div>
                </div>

                <form onSubmit={submit} className="bg-card grid gap-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="grid gap-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="font-semibold">Input Stok Darah Publik per Komponen</h2>
                                <StatusBadge
                                    label={manualEnabled ? 'Input Manual Dashboard' : 'Otomatis dari Kantong Rilis'}
                                    tone={manualEnabled ? 'info' : 'success'}
                                />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Centang <strong>Tampil</strong> untuk memilih komponen yang tampil pada tabel publik, lalu isi jumlah tiap golongan
                                darah.
                                {updatedAt && ` Terakhir diperbarui: ${formatDateTime(updatedAt)}.`}
                            </p>
                        </div>

                        {can.editPublicStock && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="button" variant="outline" size="sm" onClick={fillFromAuto}>
                                    <RefreshCw /> Salin dari Kantong Rilis
                                </Button>
                                {manualEnabled && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.post(route('dashboard.public-stock.reset'), {}, { preserveScroll: true })}
                                    >
                                        <RotateCcw /> Mode Otomatis
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>

                    {firstError && (
                        <p role="alert" className="text-destructive rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-sm">
                            {firstError}
                        </p>
                    )}

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full min-w-[700px] border-collapse text-sm">
                            <thead>
                                <tr className="bg-[#D71920] text-xs font-bold tracking-wider text-white uppercase">
                                    <th className="w-20 px-3 py-3 text-center">Tampil</th>
                                    <th className="px-4 py-3 text-left">Jenis Komponen</th>
                                    <th className="w-28 px-3 py-3 text-center">Gol A</th>
                                    <th className="w-28 px-3 py-3 text-center">Gol B</th>
                                    <th className="w-28 px-3 py-3 text-center">Gol O</th>
                                    <th className="w-28 px-3 py-3 text-center">Gol AB</th>
                                    <th className="w-28 px-4 py-3 text-right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {data.rows.map((row, index) => {
                                    const meta = rowMap.get(row.id);
                                    const rowSum = Number(row.A || 0) + Number(row.B || 0) + Number(row.O || 0) + Number(row.AB || 0);

                                    return (
                                        <tr key={row.id} className={!row.show_public ? 'bg-muted/30 text-muted-foreground' : ''}>
                                            <td className="px-3 py-2.5 text-center">
                                                <Checkbox
                                                    checked={row.show_public}
                                                    disabled={!can.editPublicStock}
                                                    aria-label={`Tampilkan ${meta?.name ?? row.id}`}
                                                    onCheckedChange={(checked) => updateRow(index, { show_public: checked === true })}
                                                />
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <div className="text-foreground font-medium">{meta?.name ?? `#${row.id}`}</div>
                                                <div className="text-muted-foreground font-mono text-xs">{meta?.code}</div>
                                            </td>
                                            {(['A', 'B', 'O', 'AB'] as const).map((abo) => (
                                                <td key={abo} className="px-2 py-2">
                                                    <Input
                                                        type="number"
                                                        min={0}
                                                        max={999999}
                                                        disabled={!can.editPublicStock}
                                                        value={row[abo]}
                                                        aria-label={`${meta?.code ?? row.id} Golongan ${abo}`}
                                                        onChange={(e) =>
                                                            updateRow(index, {
                                                                [abo]: Math.max(0, Number.parseInt(e.target.value || '0', 10) || 0),
                                                            })
                                                        }
                                                        className="h-9 text-center tabular-nums"
                                                    />
                                                    <InputError message={errorFor(`rows.${index}.${abo}`)} />
                                                </td>
                                            ))}
                                            <td className="text-foreground px-4 py-2.5 text-right font-semibold tabular-nums">
                                                {rowSum.toLocaleString('id-ID')}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                            <tfoot>
                                <tr className="bg-muted/40 border-t font-bold">
                                    <td colSpan={2} className="px-4 py-3 text-left">
                                        Total Ditampilkan di Publik
                                    </td>
                                    <td className="px-3 py-3 text-center tabular-nums">{totalByAbo.A.toLocaleString('id-ID')}</td>
                                    <td className="px-3 py-3 text-center tabular-nums">{totalByAbo.B.toLocaleString('id-ID')}</td>
                                    <td className="px-3 py-3 text-center tabular-nums">{totalByAbo.O.toLocaleString('id-ID')}</td>
                                    <td className="px-3 py-3 text-center tabular-nums">{totalByAbo.AB.toLocaleString('id-ID')}</td>
                                    <td className="text-primary px-4 py-3 text-right tabular-nums">{grandTotal.toLocaleString('id-ID')}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {can.editPublicStock && (
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            <Button type="submit" disabled={processing}>
                                {processing ? <LoaderCircle className="animate-spin" /> : <Save />}
                                Simpan &amp; Terbitkan Stok Publik
                            </Button>
                        </div>
                    )}
                </form>
            </div>

            {addingComponent && <AddComponentDialog onClose={() => setAddingComponent(false)} />}
        </AppLayout>
    );
}

function AddComponentDialog({ onClose }: { onClose: () => void }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        show_public: true as boolean,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('dashboard.public-stock.components.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Tambah Jenis Komponen Darah</DialogTitle>
                        <DialogDescription>Komponen baru akan ditambahkan ke daftar stok publik dan master data komponen darah.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="comp-code">Kode Komponen *</Label>
                        <Input
                            id="comp-code"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value.toUpperCase())}
                            placeholder="Mis. CRY / AHF / FFP"
                            required
                        />
                        <InputError message={errors.code} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="comp-name">Nama Komponen *</Label>
                        <Input
                            id="comp-name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Mis. Cryoprecipitate / Anti-Hemophilic Factor"
                            required
                        />
                        <InputError message={errors.name} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={data.show_public} onCheckedChange={(checked) => setData('show_public', checked === true)} />
                        Langsung tampilkan di halaman stok publik
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan Komponen
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
