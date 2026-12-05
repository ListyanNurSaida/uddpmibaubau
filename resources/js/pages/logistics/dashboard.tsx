import { qty } from '@/components/logistics/logistics-ui';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, BookOpenText, Boxes, CalendarClock, ClipboardList, PackageX, Wrench } from 'lucide-react';
import { type ReactNode } from 'react';

type LotRow = {
    id: number;
    item_id: number;
    item_name: string;
    unit: string | null;
    warehouse: string;
    label: string;
    quantity: number;
    expiry_date: string | null;
    days_left: number | null;
};

interface Props {
    alerts: { low_stock: number; out_of_stock: number; expiring: number; expired: number; maintenance_due: number; loans_overdue: number };
    queues: Record<string, number>;
    lowStock: Array<{ id: number; code: string; name: string; unit: string | null; stock: number; min_stock: number }>;
    expiring: LotRow[];
    expired: LotRow[];
    emergencies: Array<{ id: number; number: string; unit: string | null; posted_at: string | null; overdue: boolean }>;
    assets: Array<{
        id: number;
        code: string;
        name: string;
        next_maintenance_at: string | null;
        loan_due_at: string | null;
        borrower: string | null;
    }>;
    recent: Array<{
        id: number;
        document_id: number;
        document_number: string;
        type_label: string;
        item_name: string;
        warehouse: string;
        quantity: number;
        occurred_at: string;
    }>;
    settings: { expiry_warning_days: number; emergency_approval_hours: number };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Logistik', href: '/logistics' }];

export default function LogisticsDashboard({ alerts, queues, lowStock, expiring, expired, emergencies, assets, recent, settings }: Props) {
    const tiles = [
        {
            label: 'Di bawah stok minimum',
            value: alerts.low_stock,
            href: route('logistics.stock.index', { status: 'low' }),
            icon: AlertTriangle,
            tone: 'warning',
        },
        {
            label: 'Stok habis (ada minimum)',
            value: alerts.out_of_stock,
            href: route('logistics.stock.index', { status: 'out' }),
            icon: PackageX,
            tone: 'danger',
        },
        {
            label: `Kedaluwarsa ≤ ${settings.expiry_warning_days} hari`,
            value: alerts.expiring,
            href: route('logistics.stock.index', { view: 'lots', expiry: 'expiring' }),
            icon: CalendarClock,
            tone: 'warning',
        },
        {
            label: 'Sudah kedaluwarsa (masih di stok)',
            value: alerts.expired,
            href: route('logistics.stock.index', { view: 'lots', expiry: 'expired' }),
            icon: PackageX,
            tone: 'danger',
        },
        {
            label: 'Aset jatuh tempo pemeliharaan',
            value: alerts.maintenance_due,
            href: route('logistics.assets.index', { due: 'maintenance' }),
            icon: Wrench,
            tone: 'warning',
        },
        {
            label: 'Pinjaman aset terlambat',
            value: alerts.loans_overdue,
            href: route('logistics.assets.index', { due: 'loan' }),
            icon: Wrench,
            tone: 'danger',
        },
    ];

    const work = [
        {
            label: 'Pengadaan menunggu persetujuan',
            value: queues.purchase_requests,
            href: route('logistics.documents.index', { type: 'purchase_request', status: 'submitted' }),
        },
        {
            label: 'Penerimaan menunggu pemeriksaan',
            value: queues.receipts_inspection,
            href: route('logistics.documents.index', { type: 'goods_receipt', status: 'inspection' }),
        },
        {
            label: 'Permintaan barang menunggu persetujuan',
            value: queues.issue_requests,
            href: route('logistics.documents.index', { type: 'issue_request', status: 'submitted' }),
        },
        {
            label: 'Permintaan disetujui, belum dikeluarkan',
            value: queues.issues_to_prepare,
            href: route('logistics.documents.index', { type: 'issue_request', status: 'approved' }),
        },
        {
            label: 'Dikeluarkan, belum dikonfirmasi penerima',
            value: queues.issues_unconfirmed,
            href: route('logistics.documents.index', { type: 'issue_request', status: 'issued' }),
        },
        {
            label: 'Barang rusak/hilang menunggu pengesahan',
            value: queues.writeoffs,
            href: route('logistics.documents.index', { type: 'writeoff', status: 'submitted' }),
        },
        { label: 'Stock opname berjalan', value: queues.opnames, href: route('logistics.documents.index', { type: 'opname' }) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Logistik" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Logistik & Inventaris"
                    description="Saldo dihitung dari kartu stok. Peringatan dikirim setiap pagi ke petugas terkait."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('logistics.card')}>
                                    <BookOpenText /> Kartu stok
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('logistics.stock.index')}>
                                    <Boxes /> Saldo stok
                                </Link>
                            </Button>
                        </>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                    {tiles.map((tile) => (
                        <Link key={tile.label} href={tile.href} className="hover:bg-muted/40 grid gap-1 rounded-xl border p-4 transition-colors">
                            <tile.icon
                                className={cn(
                                    'size-5',
                                    tile.value > 0 ? (tile.tone === 'danger' ? 'text-red-600' : 'text-amber-600') : 'text-muted-foreground',
                                )}
                            />
                            <span className="text-2xl font-semibold tabular-nums">{tile.value}</span>
                            <span className="text-muted-foreground text-xs">{tile.label}</span>
                        </Link>
                    ))}
                </div>

                {(queues.emergency_pending > 0 || emergencies.length > 0) && (
                    <Panel title={`Pengeluaran darurat belum disahkan (batas ${settings.emergency_approval_hours} jam)`} tone="danger">
                        <ul className="grid gap-1 text-sm">
                            {emergencies.map((item) => (
                                <li key={item.id} className="flex flex-wrap items-center gap-2">
                                    <Link href={route('logistics.documents.show', item.id)} className="font-mono font-semibold hover:underline">
                                        {item.number}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {item.unit ?? '—'} · {formatDateTime(item.posted_at)}
                                    </span>
                                    {item.overdue && (
                                        <span className="rounded bg-red-100 px-1.5 text-xs font-semibold text-red-800">Lewat batas</span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Panel title="Antrean kerja">
                        <ul className="grid gap-1.5 text-sm">
                            {work.map((item) => (
                                <li key={item.label}>
                                    <Link
                                        href={item.href}
                                        className="hover:bg-muted/40 -mx-2 flex items-center justify-between gap-2 rounded px-2 py-1"
                                    >
                                        <span className="flex items-center gap-2">
                                            <ClipboardList className="text-muted-foreground size-4" /> {item.label}
                                        </span>
                                        <span className={cn('tabular-nums', item.value > 0 ? 'font-semibold' : 'text-muted-foreground')}>
                                            {item.value}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title="Di bawah stok minimum">
                        {lowStock.length === 0 ? (
                            <Empty>Tidak ada.</Empty>
                        ) : (
                            <ul className="grid gap-1.5 text-sm">
                                {lowStock.map((item) => (
                                    <li key={item.id} className="flex justify-between gap-2">
                                        <Link href={route('logistics.card', { item_id: item.id })} className="hover:underline">
                                            {item.name}
                                        </Link>
                                        <span className="font-mono text-xs">
                                            {qty(item.stock)} / min {qty(item.min_stock)} {item.unit}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel title="Kedaluwarsa">
                        {expired.length + expiring.length === 0 ? (
                            <Empty>Tidak ada batch yang perlu diperhatikan.</Empty>
                        ) : (
                            <ul className="grid gap-1.5 text-sm">
                                {[...expired, ...expiring].slice(0, 10).map((lot) => (
                                    <li key={lot.id} className="grid">
                                        <span className="flex justify-between gap-2">
                                            <span>{lot.item_name}</span>
                                            <span
                                                className={cn('text-xs font-semibold', (lot.days_left ?? 0) < 0 ? 'text-red-700' : 'text-amber-700')}
                                            >
                                                {(lot.days_left ?? 0) < 0 ? 'Kedaluwarsa' : `${lot.days_left} hari`}
                                            </span>
                                        </span>
                                        <span className="text-muted-foreground text-xs">
                                            {lot.label} · {qty(lot.quantity)} {lot.unit} · {lot.warehouse}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-[2fr_1fr]">
                    <Panel title="Transaksi terakhir">
                        {recent.length === 0 ? (
                            <Empty>Belum ada transaksi.</Empty>
                        ) : (
                            <ul className="grid gap-1.5 text-sm">
                                {recent.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            <Link
                                                href={route('logistics.documents.show', item.document_id)}
                                                className="font-mono text-xs font-semibold hover:underline"
                                            >
                                                {item.document_number}
                                            </Link>{' '}
                                            {item.type_label} · {item.item_name} · {item.warehouse}
                                        </span>
                                        <span className={cn('font-mono text-xs', item.quantity > 0 ? 'text-emerald-700' : 'text-red-700')}>
                                            {item.quantity > 0 ? '+' : ''}
                                            {qty(item.quantity)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel title="Aset perlu perhatian">
                        {assets.length === 0 ? (
                            <Empty>Tidak ada.</Empty>
                        ) : (
                            <ul className="grid gap-1.5 text-sm">
                                {assets.map((asset) => (
                                    <li key={asset.id} className="grid">
                                        <Link href={route('logistics.assets.show', asset.id)} className="hover:underline">
                                            {asset.code} — {asset.name}
                                        </Link>
                                        <span className="text-muted-foreground text-xs">
                                            {asset.loan_due_at
                                                ? `Dipinjam ${asset.borrower}, kembali ${formatDate(asset.loan_due_at)}`
                                                : `Pemeliharaan ${formatDate(asset.next_maintenance_at)}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            </div>
        </AppLayout>
    );
}

function Panel({ title, children, tone }: { title: string; children: ReactNode; tone?: 'danger' }) {
    return (
        <section className={cn('grid content-start gap-3 rounded-xl border p-5', tone === 'danger' && 'border-red-300')}>
            <h2 className="font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="text-muted-foreground text-sm">{children}</p>;
}
