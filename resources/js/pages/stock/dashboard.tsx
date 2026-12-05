import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { ComponentStatusBadge, ExpiryText } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, BookOpenText, Boxes, ClipboardCheck, FlaskConical, Scale, Thermometer } from 'lucide-react';

interface Count {
    component_type_id: number;
    abo: string | null;
    rh: string | null;
    status: string;
    total: number;
}

interface Props {
    types: Array<{ id: number; code: string; name: string }>;
    counts: Count[];
    groups: Array<{ abo: string; rh: string; label: string }>;
    alerts: Array<{ component: string; abo: string; available: number; level: string; critical_below: number; low_below: number }>;
    nearExpiry: Array<{
        id: number;
        component_number: string;
        type: string;
        blood_group: string | null;
        status: string;
        expires_at: string;
        expired: boolean;
    }>;
    nearExpiryDays: number;
    work: Record<
        'lab_pending' | 'lab_validation' | 'processing' | 'ready_to_release' | 'unfit_or_expired' | 'adjustments' | 'temperature_alerts',
        number
    >;
    parametersConfigured: boolean;
    recent: Array<{
        id: number;
        component_id: number;
        component_number: string;
        type_label: string;
        quantity: number;
        occurred_at: string;
        performer: string | null;
    }>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Stok Darah', href: '/stock' }];

export default function StockDashboard({ types, counts, groups, alerts, nearExpiry, nearExpiryDays, work, parametersConfigured, recent }: Props) {
    const total = (typeId: number, abo: string | null, rh: string | null, status: string) =>
        counts
            .filter((row) => row.component_type_id === typeId && row.abo === abo && row.rh === rh && row.status === status)
            .reduce((sum, row) => sum + row.total, 0);
    const unconfirmed = (typeId: number, status: string) =>
        counts
            .filter((row) => row.component_type_id === typeId && row.abo === null && row.status === status)
            .reduce((sum, row) => sum + row.total, 0);
    const shownTypes = types.filter((type) => counts.some((row) => row.component_type_id === type.id));

    const tiles = [
        { label: 'Menunggu hasil lab', value: work.lab_pending, href: route('lab.index'), icon: FlaskConical },
        { label: 'Menunggu validasi lab', value: work.lab_validation, href: route('lab.index', { tab: 'submitted' }), icon: ClipboardCheck },
        { label: 'Kantong belum diolah', value: work.processing, href: route('stock.processing.index'), icon: Boxes },
        {
            label: 'Siap dirilis',
            value: work.ready_to_release,
            href: route('stock.components.index', { status: 'quarantine' }),
            icon: ClipboardCheck,
        },
        {
            label: 'Tidak layak / kedaluwarsa',
            value: work.unfit_or_expired,
            href: route('stock.components.index', { status: 'unfit' }),
            icon: AlertTriangle,
            warn: true,
        },
        { label: 'Penyesuaian menunggu', value: work.adjustments, href: route('stock.adjustments.index'), icon: Scale },
        {
            label: 'Suhu di luar rentang (24 jam)',
            value: work.temperature_alerts,
            href: route('stock.temperatures.index', { alerts: 1 }),
            icon: Thermometer,
            warn: true,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stok Darah" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard Stok Darah"
                    description="Stok dihitung dari transaksi resmi. Angka tersedia = rilis dan belum kedaluwarsa."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('stock.card')}>
                                    <BookOpenText /> Kartu Stok
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('stock.components.index')}>
                                    Daftar Kantong <ArrowRight />
                                </Link>
                            </Button>
                        </>
                    }
                />

                {!parametersConfigured && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        Parameter uji wajib rilis belum dikonfigurasi; tidak ada produk yang dapat dirilis sampai Pengaturan → Parameter Laboratorium
                        diisi sesuai SOP.
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                    {tiles.map((tile) => (
                        <Link
                            key={tile.label}
                            href={tile.href}
                            className={cn(
                                'hover:bg-muted/40 grid gap-1 rounded-xl border p-4 transition-colors',
                                tile.warn && tile.value > 0 && 'border-red-300 dark:border-red-800',
                            )}
                        >
                            <tile.icon className={cn('size-4', tile.warn && tile.value > 0 ? 'text-destructive' : 'text-muted-foreground')} />
                            <span className="text-2xl font-semibold tabular-nums">{tile.value}</span>
                            <span className="text-muted-foreground text-xs">{tile.label}</span>
                        </Link>
                    ))}
                </div>

                {alerts.length > 0 && (
                    <section className="grid gap-2 rounded-xl border border-red-200 p-4 dark:border-red-900">
                        <h2 className="flex items-center gap-2 text-sm font-semibold">
                            <AlertTriangle className="text-destructive size-4" /> Stok di bawah ambang
                        </h2>
                        <ul className="grid gap-1 text-sm md:grid-cols-2">
                            {alerts.map((alert, index) => (
                                <li key={index} className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2">
                                    <span>
                                        <strong>{alert.abo}</strong> · {alert.component}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <span className="tabular-nums">{alert.available} kantong</span>
                                        <StatusBadge
                                            label={alert.level === 'critical' ? 'Kritis' : 'Menipis'}
                                            tone={alert.level === 'critical' ? 'danger' : 'warning'}
                                        />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="grid gap-2">
                    <h2 className="font-semibold">Stok per komponen & golongan</h2>
                    <p className="text-muted-foreground text-xs">Angka besar = tersedia (rilis). Angka kecil = karantina menunggu rilis.</p>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <th className="px-3 py-2 text-left font-medium">Komponen</th>
                                    {groups.map((group) => (
                                        <th key={group.label} className="px-3 py-2 text-center font-semibold">
                                            {group.label}
                                        </th>
                                    ))}
                                    <th className="text-muted-foreground px-3 py-2 text-center font-medium">Belum dikonfirmasi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {shownTypes.length === 0 && (
                                    <tr>
                                        <td colSpan={groups.length + 2} className="text-muted-foreground px-3 py-6 text-center">
                                            Belum ada produk di stok.
                                        </td>
                                    </tr>
                                )}
                                {shownTypes.map((type) => (
                                    <tr key={type.id}>
                                        <td className="px-3 py-2">
                                            <span className="font-medium">{type.code}</span>{' '}
                                            <span className="text-muted-foreground text-xs">{type.name}</span>
                                        </td>
                                        {groups.map((group) => {
                                            const released = total(type.id, group.abo, group.rh, 'released');
                                            const quarantine = total(type.id, group.abo, group.rh, 'quarantine');

                                            return (
                                                <td key={group.label} className="px-3 py-2 text-center tabular-nums">
                                                    <Link
                                                        href={route('stock.components.index', {
                                                            component_type_id: type.id,
                                                            abo: group.abo,
                                                            rh: group.rh,
                                                            status: 'in_stock',
                                                        })}
                                                        className={cn('block', released === 0 && 'text-muted-foreground')}
                                                    >
                                                        <span className="text-base font-semibold">{released}</span>
                                                        {quarantine > 0 && (
                                                            <span className="text-muted-foreground block text-[11px]">+{quarantine} karantina</span>
                                                        )}
                                                    </Link>
                                                </td>
                                            );
                                        })}
                                        <td className="text-muted-foreground px-3 py-2 text-center tabular-nums">
                                            {unconfirmed(type.id, 'quarantine') || '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="grid content-start gap-2">
                        <h2 className="font-semibold">Mendekati/lewat kedaluwarsa (≤ {nearExpiryDays} hari)</h2>
                        {nearExpiry.length === 0 ? (
                            <p className="text-muted-foreground rounded-xl border p-4 text-sm">Tidak ada.</p>
                        ) : (
                            <ul className="divide-y rounded-xl border text-sm">
                                {nearExpiry.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                        <Link href={route('stock.components.show', item.id)} className="font-mono text-xs hover:underline">
                                            {item.component_number}
                                        </Link>
                                        <span className="text-muted-foreground text-xs">
                                            {item.type} · {item.blood_group ?? '?'}
                                        </span>
                                        <ComponentStatusBadge status={item.status} expired={item.expired} />
                                        <ExpiryText iso={item.expires_at} nearDays={nearExpiryDays} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <section className="grid content-start gap-2">
                        <h2 className="font-semibold">Transaksi terakhir</h2>
                        {recent.length === 0 ? (
                            <p className="text-muted-foreground rounded-xl border p-4 text-sm">Belum ada transaksi.</p>
                        ) : (
                            <ul className="divide-y rounded-xl border text-sm">
                                {recent.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                        <span>
                                            {item.type_label}{' '}
                                            <Link
                                                href={route('stock.components.show', item.component_id)}
                                                className="font-mono text-xs hover:underline"
                                            >
                                                {item.component_number}
                                            </Link>
                                        </span>
                                        <span className="text-muted-foreground text-xs">
                                            {item.quantity > 0 ? '+1' : item.quantity < 0 ? '−1' : '±0'} · {formatDateTime(item.occurred_at)} ·{' '}
                                            {item.performer ?? 'Sistem'}
                                        </span>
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
