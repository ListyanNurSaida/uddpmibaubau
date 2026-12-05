import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { ComponentStatusBadge, ExpiryText, LabStatusBadge } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRightLeft, Ban, CheckCircle2, CircleCheck, CircleX, LoaderCircle, PackageCheck, Printer, Scale, Undo2 } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

interface Movement {
    id: number;
    type: string;
    type_label: string;
    quantity: number;
    from_status: string | null;
    to_status: string;
    from_location: string | null;
    to_location: string | null;
    hospital: string | null;
    reference: string | null;
    reason: string | null;
    has_evidence: boolean;
    performer: string | null;
    approver: string | null;
    occurred_at: string;
}

interface Props {
    component: {
        id: number;
        component_number: string;
        type: string | null;
        type_code: string | null;
        blood_group: string | null;
        status: string;
        expired: boolean;
        produced_at: string;
        expires_at: string;
        location: string | null;
        storage_location_id: number | null;
        volume_ml: number | null;
        status_reason: string | null;
        hospital: string | null;
        released_at: string | null;
        barcode: string;
    };
    trace: {
        bag_number: string;
        unit_id: number;
        lab_status: string;
        lab_test_id: number | null;
        collected_at: string;
        donation_id: number;
        donation_number: string;
        siblings: Array<{ id: number; component_number: string; type: string; status: string }>;
    };
    movements: Movement[];
    checklist: Array<{ key: string; label: string; met: boolean }> | null;
    allocations: Array<{
        id: number;
        request_id: number;
        request_number: string;
        hospital: string | null;
        status: string;
        dispatch_number: string | null;
        hospital_status: string | null;
        hospital_status_label: string | null;
        hospital_status_at: string | null;
        hospital_status_reason: string | null;
        return_received_at: string | null;
        cancelled_reason: string | null;
    }>;
    pendingAdjustment: boolean;
    nearExpiryDays: number;
    options: { locations: Array<{ id: number; name: string }> };
    can: Record<'release' | 'hold' | 'transfer' | 'return' | 'discard' | 'adjust' | 'viewLab' | 'print', boolean>;
}

type Action = 'release' | 'hold' | 'transfer' | 'return' | 'discard' | 'adjust';

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm">{children || '—'}</dd>
        </div>
    );
}

export default function ComponentShow({
    component,
    trace,
    movements,
    checklist,
    allocations,
    pendingAdjustment,
    nearExpiryDays,
    options,
    can,
}: Props) {
    const [action, setAction] = useState<Action | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Stok Darah', href: '/stock' },
        { title: 'Daftar Kantong', href: '/stock/components' },
        { title: component.component_number, href: `/stock/components/${component.id}` },
    ];
    const ready = checklist?.every((item) => item.met) ?? false;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={component.component_number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={component.component_number}
                    description={`${component.type_code} — ${component.type} · ${component.blood_group ?? 'golongan belum dikonfirmasi'}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.release && (
                                <Button onClick={() => setAction('release')} disabled={!ready}>
                                    <PackageCheck /> Rilis
                                </Button>
                            )}
                            {can.return && (
                                <Button variant="outline" onClick={() => setAction('return')}>
                                    <Undo2 /> Retur
                                </Button>
                            )}
                            {can.transfer && (
                                <Button variant="outline" onClick={() => setAction('transfer')}>
                                    <ArrowRightLeft /> Pindah lokasi
                                </Button>
                            )}
                            {can.hold && (
                                <Button variant="outline" onClick={() => setAction('hold')}>
                                    Karantina
                                </Button>
                            )}
                            {can.adjust && !pendingAdjustment && (
                                <Button variant="outline" onClick={() => setAction('adjust')}>
                                    <Scale /> Penyesuaian
                                </Button>
                            )}
                            {can.discard && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setAction('discard')}>
                                    <Ban /> Musnahkan
                                </Button>
                            )}
                        </div>
                    }
                />

                {pendingAdjustment && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Ada pengajuan penyesuaian yang menunggu persetujuan.
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <dl className="grid content-start gap-4 rounded-xl border p-5 md:grid-cols-3">
                        <Info label="Status">
                            <ComponentStatusBadge status={component.status} expired={component.expired} />
                            {component.status_reason && <span className="text-muted-foreground mt-1 block text-xs">{component.status_reason}</span>}
                        </Info>
                        <Info label="Kedaluwarsa">
                            <ExpiryText iso={component.expires_at} nearDays={nearExpiryDays} />
                        </Info>
                        <Info label="Lokasi">{component.location}</Info>
                        <Info label="Diproduksi">{formatDateTime(component.produced_at)}</Info>
                        <Info label="Volume">{component.volume_ml ? `${component.volume_ml} ml` : null}</Info>
                        <Info label="Dirilis">{component.released_at ? formatDateTime(component.released_at) : null}</Info>
                        {component.hospital && <Info label="Didistribusikan ke">{component.hospital}</Info>}
                    </dl>
                    <div className="grid content-start justify-items-center gap-2 rounded-xl border p-4">
                        <img src={component.barcode} alt={`Barcode ${component.component_number}`} className="max-w-full" />
                        {can.print && (
                            <Button size="sm" variant="ghost" onClick={() => window.print()}>
                                <Printer /> Cetak
                            </Button>
                        )}
                    </div>
                </div>

                {checklist && (
                    <section className="grid gap-2 rounded-xl border p-5">
                        <h2 className="font-semibold">Persyaratan rilis</h2>
                        <ul className="grid gap-1.5 text-sm">
                            {checklist.map((item) => (
                                <li key={item.key} className="flex items-center gap-2">
                                    {item.met ? <CircleCheck className="size-4 text-emerald-600" /> : <CircleX className="text-destructive size-4" />}
                                    <span className={item.met ? undefined : 'text-destructive'}>{item.label}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Ketertelusuran</h2>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">Donasi</span>
                        <Link href={route('donations.show', trace.donation_id)} className="font-mono text-xs underline">
                            {trace.donation_number}
                        </Link>
                        <span className="text-muted-foreground">→ kantong</span>
                        <span className="font-mono text-xs">{trace.bag_number}</span>
                        <span className="text-muted-foreground">({formatDateTime(trace.collected_at)})</span>
                        <span className="text-muted-foreground">→ lab</span>
                        {can.viewLab && trace.lab_test_id ? (
                            <Link href={route('lab.tests.show', trace.lab_test_id)}>
                                <LabStatusBadge status={trace.lab_status} />
                            </Link>
                        ) : (
                            <LabStatusBadge status={trace.lab_status} />
                        )}
                    </div>
                    {trace.siblings.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="text-muted-foreground">Produk lain dari kantong ini:</span>
                            {trace.siblings.map((sibling) => (
                                <Link
                                    key={sibling.id}
                                    href={route('stock.components.show', sibling.id)}
                                    className="bg-muted rounded-md px-2 py-0.5 font-mono text-xs hover:underline"
                                >
                                    {sibling.component_number}
                                </Link>
                            ))}
                        </div>
                    )}
                </section>

                {allocations.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="font-semibold">Permintaan & status di rumah sakit</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {allocations.map((allocation) => (
                                <li key={allocation.id} className="grid gap-1 px-4 py-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link href={route('requests.show', allocation.request_id)} className="font-mono text-xs underline">
                                            {allocation.request_number}
                                        </Link>
                                        <span>{allocation.hospital}</span>
                                        <span className="text-muted-foreground">· {allocation.status}</span>
                                        {allocation.dispatch_number && (
                                            <span className="text-muted-foreground font-mono text-xs">{allocation.dispatch_number}</span>
                                        )}
                                    </div>
                                    {allocation.hospital_status_label && (
                                        <p>
                                            <strong>{allocation.hospital_status_label}</strong>
                                            {allocation.hospital_status_at && (
                                                <span className="text-muted-foreground"> · {formatDateTime(allocation.hospital_status_at)}</span>
                                            )}
                                            {allocation.hospital_status_reason && (
                                                <span className="text-muted-foreground"> · {allocation.hospital_status_reason}</span>
                                            )}
                                        </p>
                                    )}
                                    {allocation.hospital_status === 'returned' && !allocation.return_received_at && (
                                        <p className="text-amber-700 dark:text-amber-300">
                                            RS menyatakan dikembalikan; kantong belum diterima kembali di UDD (gunakan tombol Retur).
                                        </p>
                                    )}
                                    {allocation.cancelled_reason && (
                                        <p className="text-muted-foreground text-xs">Alokasi batal: {allocation.cancelled_reason}</p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="grid gap-2">
                    <h2 className="font-semibold">Riwayat transaksi</h2>
                    <ol className="divide-y rounded-xl border text-sm">
                        {movements.map((movement) => (
                            <li key={movement.id} className="grid gap-1 px-4 py-3 md:grid-cols-[180px_1fr_auto]">
                                <span className="text-muted-foreground text-xs">{formatDateTime(movement.occurred_at)}</span>
                                <span>
                                    <strong>{movement.type_label}</strong>
                                    {movement.from_status && movement.from_status !== movement.to_status && (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {movement.from_status} → {movement.to_status}
                                        </span>
                                    )}
                                    {movement.to_location && movement.from_location !== movement.to_location && (
                                        <span className="text-muted-foreground"> · ke {movement.to_location}</span>
                                    )}
                                    {movement.hospital && <span> · {movement.hospital}</span>}
                                    {movement.reference && <span className="text-muted-foreground"> · {movement.reference}</span>}
                                    {movement.reason && <span className="text-muted-foreground block text-xs">{movement.reason}</span>}
                                    {movement.has_evidence && (
                                        <a
                                            href={route('stock.movements.evidence', movement.id)}
                                            className="text-primary text-xs underline"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            Lihat bukti
                                        </a>
                                    )}
                                </span>
                                <span className="text-muted-foreground text-xs md:text-right">
                                    {movement.quantity > 0 ? '+1' : movement.quantity < 0 ? '−1' : '±0'} · {movement.performer ?? 'Sistem'}
                                    {movement.approver && ` · disetujui ${movement.approver}`}
                                </span>
                            </li>
                        ))}
                    </ol>
                </section>
            </div>

            {action && <ActionDialog action={action} component={component} options={options} onClose={() => setAction(null)} />}
        </AppLayout>
    );
}

const titles: Record<Action, string> = {
    release: 'Rilis produk',
    hold: 'Kembalikan ke karantina',
    transfer: 'Pindah lokasi penyimpanan',
    return: 'Catat retur dari rumah sakit',
    discard: 'Musnahkan produk',
    adjust: 'Ajukan penyesuaian stok',
};

function ActionDialog({
    action,
    component,
    options,
    onClose,
}: {
    action: Action;
    component: Props['component'];
    options: Props['options'];
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        reason: '',
        storage_location_id: action === 'transfer' ? '' : String(component.storage_location_id ?? ''),
        direction: component.status === 'written_off' ? 'in' : 'out',
        evidence: null as File | null,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const routes: Record<Action, string> = {
        release: route('stock.components.release', component.id),
        hold: route('stock.components.hold', component.id),
        transfer: route('stock.components.transfer', component.id),
        return: route('stock.components.return', component.id),
        discard: route('stock.components.discard', component.id),
        adjust: route('stock.adjustments.store', component.id),
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(routes[action], { preserveScroll: true, forceFormData: action === 'discard' || action === 'adjust', onSuccess: onClose });
    };

    const needsReason = ['hold', 'return', 'discard', 'adjust', 'transfer'].includes(action);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{titles[action]}</DialogTitle>
                        <DialogDescription>{component.component_number}</DialogDescription>
                    </DialogHeader>

                    {action === 'release' && (
                        <p className="text-sm">Semua persyaratan terpenuhi. Produk akan tersedia untuk distribusi dan dihitung di stok publik.</p>
                    )}

                    {action === 'adjust' && (
                        <div className="grid gap-2">
                            <Label htmlFor="direction">Jenis penyesuaian</Label>
                            <NativeSelect id="direction" value={data.direction} onChange={(e) => setData('direction', e.target.value)}>
                                {component.status !== 'written_off' && <option value="out">Tidak ada secara fisik — hapus bukukan (−1)</option>}
                                {component.status === 'written_off' && <option value="in">Ditemukan kembali — masuk karantina (+1)</option>}
                            </NativeSelect>
                            <p className="text-muted-foreground text-xs">Stok baru berubah setelah disetujui petugas lain yang berwenang.</p>
                        </div>
                    )}

                    {(action === 'transfer' || action === 'return') && (
                        <div className="grid gap-2">
                            <Label htmlFor="storage_location_id">{action === 'return' ? 'Disimpan di' : 'Lokasi tujuan'}</Label>
                            <NativeSelect
                                id="storage_location_id"
                                value={data.storage_location_id}
                                onChange={(e) => setData('storage_location_id', e.target.value)}
                            >
                                <option value="">Pilih…</option>
                                {options.locations
                                    .filter((location) => action !== 'transfer' || location.id !== component.storage_location_id)
                                    .map((location) => (
                                        <option key={location.id} value={location.id}>
                                            {location.name}
                                        </option>
                                    ))}
                            </NativeSelect>
                            <InputError message={errors.storage_location_id} />
                        </div>
                    )}

                    {needsReason && (
                        <div className="grid gap-2">
                            <Label htmlFor="reason">{action === 'transfer' ? 'Keterangan (opsional)' : 'Alasan *'}</Label>
                            <Textarea id="reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={2} />
                            <InputError message={errors.reason} />
                        </div>
                    )}

                    {(action === 'discard' || action === 'adjust') && (
                        <div className="grid gap-2">
                            <Label htmlFor="evidence">
                                {action === 'adjust' ? 'Bukti (berita acara/foto) *' : 'Berita acara pemusnahan (opsional)'}
                            </Label>
                            <Input
                                id="evidence"
                                type="file"
                                accept=".pdf,image/png,image/jpeg"
                                onChange={(e) => setData('evidence', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={errors.evidence} />
                        </div>
                    )}

                    <InputError message={errorFor('component') ?? errorFor('direction')} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing} variant={action === 'discard' ? 'destructive' : 'default'}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <CheckCircle2 />}
                            {titles[action]}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
