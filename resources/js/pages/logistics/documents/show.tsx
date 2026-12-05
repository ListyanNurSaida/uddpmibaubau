import { Info } from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
import {
    type DocEvent,
    type DocFile,
    DocumentFiles,
    type DocumentLine,
    type DocumentRow,
    DocumentStatusBadge,
    DocumentTimeline,
    type ItemOption,
    ItemSelect,
    lotLabel,
    type LotOption,
    LotSelect,
    type Movement,
    type Option,
    qty,
} from '@/components/logistics/logistics-ui';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Ban,
    CheckCircle2,
    ClipboardCheck,
    FilePlus2,
    LoaderCircle,
    PackageCheck,
    Pencil,
    Printer,
    Send,
    ShieldAlert,
    Undo2,
    Upload,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

type Detail = DocumentRow & {
    type_label_long: string;
    warehouse_id: number | null;
    parent_id: number | null;
    reference_number: string | null;
    invoice_number: string | null;
    reason_label: string | null;
    needed_by: string | null;
    expected_at: string | null;
    notes: string | null;
    approver: string | null;
    approved_at: string | null;
    approval_note: string | null;
    poster: string | null;
    posted_at: string | null;
    receiver: string | null;
    recipient_name: string | null;
    received_at: string | null;
    canceller: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    parent: { id: number; number: string; type_label: string; status_label: string } | null;
    children: Array<{ id: number; number: string; type_label: string; status_label: string; document_date: string }>;
};

type Can = Record<
    | 'approve'
    | 'reject'
    | 'self_blocked'
    | 'edit'
    | 'issue_order'
    | 'cancel'
    | 'create_order'
    | 'create_receipt'
    | 'inspect'
    | 'prepare'
    | 'confirm'
    | 'confirm_self'
    | 'approve_emergency'
    | 'count'
    | 'reverse'
    | 'upload',
    boolean
>;

interface Props {
    document: Detail;
    lines: DocumentLine[];
    movements: Movement[];
    events: DocEvent[];
    files: DocFile[];
    can: Can;
    options: { warehouses: Option[]; items: ItemOption[] } | null;
    lots: LotOption[];
    fileKinds: Record<string, string>;
    separateInspection: boolean;
}

type Pending = 'reject' | 'cancel' | 'reverse' | 'issue_order' | 'approve' | 'approve_emergency' | null;

export default function DocumentShow({ document, lines, movements, events, files, can, options, lots, fileKinds, separateInspection }: Props) {
    const [pending, setPending] = useState<Pending>(null);
    const [processing, setProcessing] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const type = document.type;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: document.type_label, href: route('logistics.documents.index', { type }) },
        { title: document.number, href: route('logistics.documents.show', document.id) },
    ];

    const post = (name: string, payload: Record<string, unknown> = {}) =>
        router.post(route(name, document.id), payload as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setPending(null),
        });

    const priced = ['purchase_request', 'purchase_order', 'goods_receipt'].includes(type);
    const approveIssue = type === 'issue_request' && can.approve;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={document.number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={document.number}
                    description={document.type_label_long}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('logistics.documents.print', document.id)}>
                                    <Printer /> Cetak
                                </Link>
                            </Button>
                            {can.edit && (
                                <Button variant="outline" asChild>
                                    <Link href={route('logistics.documents.edit', document.id)}>
                                        <Pencil /> Ubah draf
                                    </Link>
                                </Button>
                            )}
                            {can.issue_order && (
                                <Button onClick={() => setPending('issue_order')}>
                                    <Send /> Terbitkan PO
                                </Button>
                            )}
                            {can.create_order && (
                                <Button asChild>
                                    <Link href={route('logistics.documents.create', { type: 'purchase_order', parent: document.id })}>
                                        <FilePlus2 /> Buat PO
                                    </Link>
                                </Button>
                            )}
                            {can.create_receipt && (
                                <Button asChild>
                                    <Link href={route('logistics.documents.create', { type: 'goods_receipt', parent: document.id })}>
                                        <PackageCheck /> Catat penerimaan
                                    </Link>
                                </Button>
                            )}
                            {can.approve && !approveIssue && (
                                <Button onClick={() => setPending('approve')}>
                                    <CheckCircle2 /> {type === 'opname' || type === 'writeoff' ? 'Sahkan' : 'Setujui'}
                                </Button>
                            )}
                            {can.approve_emergency && (
                                <Button onClick={() => setPending('approve_emergency')}>
                                    <ShieldAlert /> Sahkan pengeluaran darurat
                                </Button>
                            )}
                            {can.confirm && (
                                <Button onClick={() => (can.confirm_self ? post('logistics.documents.confirm') : setConfirming(true))}>
                                    <ClipboardCheck /> {can.confirm_self ? 'Konfirmasi barang diterima' : 'Catat serah terima'}
                                </Button>
                            )}
                            {can.reject && (
                                <Button variant="outline" onClick={() => setPending('reject')}>
                                    {type === 'opname' ? <Undo2 /> : <XCircle />} {type === 'opname' ? 'Hitung ulang' : 'Tolak'}
                                </Button>
                            )}
                            {can.cancel && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setPending('cancel')}>
                                    <Ban /> Batalkan
                                </Button>
                            )}
                            {can.reverse && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setPending('reverse')}>
                                    <Undo2 /> Reversal
                                </Button>
                            )}
                        </div>
                    }
                />

                {can.self_blocked && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Pemisahan tugas: dokumen ini Anda buat/ajukan sendiri, sehingga {type === 'goods_receipt' ? 'pemeriksaan' : 'persetujuan'}{' '}
                        harus dilakukan pejabat lain.
                    </p>
                )}
                {document.emergency_pending && (
                    <p className="rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900 dark:bg-red-950 dark:text-red-200">
                        Pengeluaran darurat ini belum disahkan pejabat berwenang.
                    </p>
                )}
                {(document.status === 'cancelled' || document.status === 'reversed' || document.status === 'rejected') &&
                    (document.cancel_reason || document.approval_note) && (
                        <p className="text-destructive rounded-lg border border-red-300 px-4 py-2 text-sm">
                            {document.status_label}: {document.cancel_reason ?? document.approval_note}
                            {document.canceller && ` — ${document.canceller}, ${formatDateTime(document.cancelled_at)}`}
                        </p>
                    )}

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="grid content-start gap-4">
                        <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                            <Info label="Status">
                                <div className="grid gap-1">
                                    <DocumentStatusBadge
                                        label={document.status_label}
                                        tone={document.status_tone}
                                        emergencyPending={document.emergency_pending}
                                    />
                                    {document.receipt_result_label && (
                                        <span className="text-muted-foreground text-xs">{document.receipt_result_label}</span>
                                    )}
                                </div>
                            </Info>
                            <Info label="Tanggal dokumen">{formatDate(document.document_date)}</Info>
                            {document.warehouse && <Info label={type === 'transfer' ? 'Gudang asal' : 'Gudang'}>{document.warehouse}</Info>}
                            {document.target_warehouse && <Info label="Gudang tujuan">{document.target_warehouse}</Info>}
                            {document.vendor && <Info label="Vendor">{document.vendor}</Info>}
                            {document.work_unit && <Info label="Unit">{document.work_unit}</Info>}
                            {document.requester && <Info label="Pemohon">{document.requester}</Info>}
                            {document.creator && document.creator !== document.requester && <Info label="Dicatat oleh">{document.creator}</Info>}
                            {document.needed_by && <Info label="Dibutuhkan">{formatDate(document.needed_by)}</Info>}
                            {document.expected_at && <Info label="Perkiraan datang">{formatDate(document.expected_at)}</Info>}
                            {document.reference_number && <Info label="Nomor surat jalan/referensi">{document.reference_number}</Info>}
                            {document.invoice_number && <Info label="Nomor faktur">{document.invoice_number}</Info>}
                            {document.reason_label && <Info label="Jenis kejadian">{document.reason_label}</Info>}
                            {document.approved_at && (
                                <Info label={type === 'goods_receipt' ? 'Diperiksa' : 'Disetujui/disahkan'}>
                                    {document.approver}, {formatDateTime(document.approved_at)}
                                    {document.approval_note && <span className="text-muted-foreground block text-xs">{document.approval_note}</span>}
                                </Info>
                            )}
                            {document.posted_at && (
                                <Info label="Diposting">
                                    {document.poster}, {formatDateTime(document.posted_at)}
                                </Info>
                            )}
                            {document.received_at && (
                                <Info label="Diterima">
                                    {document.recipient_name}, {formatDateTime(document.received_at)}
                                    {document.receiver && document.receiver !== document.recipient_name && (
                                        <span className="text-muted-foreground block text-xs">dicatat {document.receiver}</span>
                                    )}
                                </Info>
                            )}
                            {document.total_amount && <Info label="Nilai dokumen">{formatCurrency(Number(document.total_amount))}</Info>}
                            {document.purpose && (
                                <div className="md:col-span-3">
                                    <Info label="Keperluan/keterangan">
                                        <span className="whitespace-pre-line">{document.purpose}</span>
                                    </Info>
                                </div>
                            )}
                            {document.notes && (
                                <div className="md:col-span-3">
                                    <Info label="Catatan">{document.notes}</Info>
                                </div>
                            )}
                            {(document.parent || document.children.length > 0) && (
                                <div className="grid gap-1 text-sm md:col-span-3">
                                    {document.parent && (
                                        <span>
                                            Berdasarkan {document.parent.type_label}{' '}
                                            <Link
                                                href={route('logistics.documents.show', document.parent.id)}
                                                className="font-mono font-semibold hover:underline"
                                            >
                                                {document.parent.number}
                                            </Link>{' '}
                                            ({document.parent.status_label})
                                        </span>
                                    )}
                                    {document.children.map((child) => (
                                        <span key={child.id}>
                                            {child.type_label}{' '}
                                            <Link
                                                href={route('logistics.documents.show', child.id)}
                                                className="font-mono font-semibold hover:underline"
                                            >
                                                {child.number}
                                            </Link>{' '}
                                            · {formatDate(child.document_date)} · {child.status_label}
                                        </span>
                                    ))}
                                </div>
                            )}
                        </dl>

                        {can.inspect ? (
                            <InspectPanel documentId={document.id} lines={lines} />
                        ) : can.prepare && options ? (
                            <PreparePanel document={document} lines={lines} options={options} lots={lots} />
                        ) : approveIssue ? (
                            <ApproveIssuePanel documentId={document.id} lines={lines} />
                        ) : can.count && options ? (
                            <CountPanel documentId={document.id} lines={lines} items={options.items} />
                        ) : (
                            <LinesTable type={type} lines={lines} priced={priced} />
                        )}

                        {movements.length > 0 && (
                            <section className="grid gap-3 rounded-xl border p-5">
                                <h2 className="font-semibold">Kartu stok dari dokumen ini</h2>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="text-muted-foreground text-left text-xs">
                                            <tr className="border-b">
                                                <th className="py-2 pr-3 font-medium">Barang</th>
                                                <th className="py-2 pr-3 font-medium">Gudang</th>
                                                <th className="py-2 pr-3 font-medium">Batch</th>
                                                <th className="py-2 pr-3 font-medium">Jenis</th>
                                                <th className="py-2 pr-3 text-right font-medium">Jumlah</th>
                                                <th className="py-2 font-medium">Waktu</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {movements.map((movement) => (
                                                <tr
                                                    key={movement.id}
                                                    className={cn('border-b last:border-0', movement.is_reversal && 'text-muted-foreground')}
                                                >
                                                    <td className="py-2 pr-3">{movement.item_name}</td>
                                                    <td className="py-2 pr-3">{movement.warehouse}</td>
                                                    <td className="py-2 pr-3 text-xs">{movement.lot}</td>
                                                    <td className="py-2 pr-3">{movement.type_label}</td>
                                                    <td
                                                        className={cn(
                                                            'py-2 pr-3 text-right font-mono',
                                                            movement.quantity > 0
                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                : 'text-red-700 dark:text-red-400',
                                                        )}
                                                    >
                                                        {movement.quantity > 0 ? '+' : ''}
                                                        {qty(movement.quantity)} {movement.unit}
                                                    </td>
                                                    <td className="text-muted-foreground py-2 text-xs">{formatDateTime(movement.occurred_at)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Kartu stok tidak dapat diubah atau dihapus; koreksi dilakukan dengan reversal.
                                </p>
                            </section>
                        )}

                        <section className="grid gap-3 rounded-xl border p-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Bukti</h2>
                                {can.upload && <UploadForm documentId={document.id} kinds={fileKinds} />}
                            </div>
                            <DocumentFiles files={files} />
                        </section>
                    </div>
                    <aside className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Riwayat</h2>
                        <DocumentTimeline events={events} />
                        {type === 'goods_receipt' && (
                            <p className="text-muted-foreground border-t pt-3 text-xs">
                                {separateInspection
                                    ? 'Pemeriksa penerimaan harus berbeda dari petugas yang mencatat.'
                                    : 'Pemeriksaan boleh dilakukan petugas yang mencatat (diatur di Pengaturan Logistik).'}
                            </p>
                        )}
                    </aside>
                </div>
            </div>

            <ConfirmDialog
                open={pending === 'issue_order'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Terbitkan PO?"
                description="PO yang terbit tidak dapat diubah lagi; penerimaan barang akan mengacu ke PO ini."
                processing={processing}
                onConfirm={() => post('logistics.documents.issue-order')}
            />
            <ConfirmDialog
                open={pending === 'approve'}
                onOpenChange={(open) => !open && setPending(null)}
                title={type === 'opname' ? 'Sahkan hasil opname?' : type === 'writeoff' ? 'Sahkan berita acara?' : 'Setujui dokumen?'}
                description={
                    type === 'opname'
                        ? 'Selisih akan diposting ke kartu stok dan gudang kembali dapat bertransaksi.'
                        : type === 'writeoff'
                          ? 'Barang dikeluarkan dari stok sesuai daftar.'
                          : 'Persetujuan dicatat atas nama Anda.'
                }
                processing={processing}
                onConfirm={() => post('logistics.documents.approve')}
            />
            <ConfirmDialog
                open={pending === 'approve_emergency'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Sahkan pengeluaran darurat?"
                description="Pengesahan dicatat atas nama Anda. Bila tidak sesuai, lakukan reversal."
                processing={processing}
                onConfirm={() => post('logistics.documents.approve-emergency')}
            />
            <ConfirmDialog
                open={pending === 'reject'}
                onOpenChange={(open) => !open && setPending(null)}
                title={type === 'opname' ? 'Kembalikan untuk dihitung ulang' : 'Tolak dokumen'}
                requireReason
                processing={processing}
                onConfirm={(reason) => post('logistics.documents.reject', { reason })}
            />
            <ConfirmDialog
                open={pending === 'cancel'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Batalkan dokumen"
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) => post('logistics.documents.cancel', { reason })}
            />
            <ConfirmDialog
                open={pending === 'reverse'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Reversal dokumen"
                description="Semua baris kartu stok dokumen ini dibalik. Ditolak bila stok sudah terpakai sehingga saldo menjadi negatif."
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) => post('logistics.documents.reverse', { reason })}
            />
            {confirming && <HandoverDialog documentId={document.id} onClose={() => setConfirming(false)} />}
        </AppLayout>
    );
}

function LinesTable({ type, lines, priced }: { type: string; lines: DocumentLine[]; priced: boolean }) {
    const inspected = type === 'goods_receipt' && lines.some((line) => line.accepted_quantity !== null);
    const approved = type === 'issue_request' && lines.some((line) => line.approved_quantity !== null);
    const issued = type === 'issue_request' && lines.some((line) => line.accepted_quantity !== null);

    return (
        <section className="grid gap-3 rounded-xl border p-5">
            <h2 className="font-semibold">Daftar barang</h2>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr className="border-b">
                            <th className="py-2 pr-3 font-medium">Barang</th>
                            <th className="py-2 pr-3 text-right font-medium">
                                {type === 'opname' ? 'Sistem' : type === 'goods_receipt' ? 'Datang' : 'Jumlah'}
                            </th>
                            {type === 'opname' && <th className="py-2 pr-3 text-right font-medium">Fisik</th>}
                            {type === 'opname' && <th className="py-2 pr-3 text-right font-medium">Selisih</th>}
                            {approved && <th className="py-2 pr-3 text-right font-medium">Disetujui</th>}
                            {issued && <th className="py-2 pr-3 text-right font-medium">Dikeluarkan</th>}
                            {inspected && <th className="py-2 pr-3 text-right font-medium">Diterima</th>}
                            {inspected && <th className="py-2 pr-3 text-right font-medium">Ditolak</th>}
                            {type === 'purchase_order' && <th className="py-2 pr-3 text-right font-medium">Sisa</th>}
                            {priced && <th className="py-2 pr-3 text-right font-medium">Harga</th>}
                            {priced && <th className="py-2 pr-3 text-right font-medium">Subtotal</th>}
                            <th className="py-2 font-medium">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((line) => (
                            <tr key={line.id} className="border-b align-top last:border-0">
                                <td className="py-2 pr-3">
                                    <span className="font-medium">{line.item_name}</span>
                                    <span className="text-muted-foreground block font-mono text-xs">{line.item_code}</span>
                                    {lotLabel(line) && <span className="text-muted-foreground block text-xs">{lotLabel(line)}</span>}
                                </td>
                                <td className="py-2 pr-3 text-right font-mono">
                                    {qty(type === 'opname' ? line.system_quantity : line.quantity)} {line.unit}
                                </td>
                                {type === 'opname' && <td className="py-2 pr-3 text-right font-mono">{qty(line.accepted_quantity)}</td>}
                                {type === 'opname' && (
                                    <td
                                        className={cn(
                                            'py-2 pr-3 text-right font-mono',
                                            (line.difference ?? 0) !== 0 && 'font-semibold text-red-700 dark:text-red-400',
                                        )}
                                    >
                                        {(line.difference ?? 0) > 0 ? '+' : ''}
                                        {qty(line.difference)}
                                    </td>
                                )}
                                {approved && <td className="py-2 pr-3 text-right font-mono">{qty(line.approved_quantity)}</td>}
                                {issued && <td className="py-2 pr-3 text-right font-mono">{qty(line.accepted_quantity)}</td>}
                                {inspected && <td className="py-2 pr-3 text-right font-mono">{qty(line.accepted_quantity)}</td>}
                                {inspected && <td className="py-2 pr-3 text-right font-mono">{qty(line.rejected_quantity)}</td>}
                                {type === 'purchase_order' && <td className="py-2 pr-3 text-right font-mono">{qty(line.remaining)}</td>}
                                {priced && (
                                    <td className="py-2 pr-3 text-right">{line.unit_price === null ? '—' : formatCurrency(line.unit_price)}</td>
                                )}
                                {priced && (
                                    <td className="py-2 pr-3 text-right">
                                        {line.line_total === null ? '—' : formatCurrency(line.line_total)}
                                        {line.tax_percent ? (
                                            <span className="text-muted-foreground block text-xs">pajak {line.tax_percent}%</span>
                                        ) : null}
                                    </td>
                                )}
                                <td className="text-muted-foreground py-2 text-xs">
                                    {[line.condition_label, line.reject_reason && `Ditolak: ${line.reject_reason}`, line.note]
                                        .filter(Boolean)
                                        .join(' · ') || '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function InspectPanel({ documentId, lines }: { documentId: number; lines: DocumentLine[] }) {
    const { data, setData, post, processing, errors } = useForm({
        note: '',
        results: Object.fromEntries(lines.map((line) => [line.id, { accepted: String(line.quantity), rejected: '0', reason: '' }])) as Record<
            number,
            { accepted: string; rejected: string; reason: string }
        >,
    });
    const errorBag = errors as Record<string, string>;
    const set = (id: number, field: 'accepted' | 'rejected' | 'reason', value: string) =>
        setData('results', { ...data.results, [id]: { ...data.results[id], [field]: value } });

    return (
        <section className="grid gap-3 rounded-xl border border-amber-300 p-5">
            <div>
                <h2 className="font-semibold">Pemeriksaan penerimaan</h2>
                <p className="text-muted-foreground text-sm">
                    Periksa jumlah, kondisi, spesifikasi, batch/kedaluwarsa, dan dokumen. Hanya jumlah diterima yang menambah stok.
                </p>
            </div>
            <InputError message={errorBag.status} />
            <div className="grid gap-3">
                {lines.map((line) => (
                    <div key={line.id} className="grid gap-3 rounded-lg border p-3 md:grid-cols-12">
                        <div className="md:col-span-4">
                            <p className="font-medium">{line.item_name}</p>
                            <p className="text-muted-foreground text-xs">
                                Datang {qty(line.quantity)} {line.unit}
                                {lotLabel(line) && ` · ${lotLabel(line)}`}
                                {line.condition_label && ` · kondisi ${line.condition_label.toLowerCase()}`}
                            </p>
                        </div>
                        <div className="grid gap-1 md:col-span-2">
                            <Label className="text-xs">Diterima</Label>
                            <Input
                                type="number"
                                min="0"
                                step="any"
                                value={data.results[line.id].accepted}
                                onChange={(e) => set(line.id, 'accepted', e.target.value)}
                                aria-label="Diterima"
                            />
                            <InputError message={errorBag[`results.${line.id}.accepted`]} />
                        </div>
                        <div className="grid gap-1 md:col-span-2">
                            <Label className="text-xs">Ditolak</Label>
                            <Input
                                type="number"
                                min="0"
                                step="any"
                                value={data.results[line.id].rejected}
                                onChange={(e) => set(line.id, 'rejected', e.target.value)}
                                aria-label="Ditolak"
                            />
                        </div>
                        <div className="grid gap-1 md:col-span-4">
                            <Label className="text-xs">Alasan tolak</Label>
                            <Input
                                value={data.results[line.id].reason}
                                onChange={(e) => set(line.id, 'reason', e.target.value)}
                                aria-label="Alasan tolak"
                            />
                            <InputError message={errorBag[`results.${line.id}.reason`]} />
                        </div>
                    </div>
                ))}
            </div>
            <div className="grid gap-1.5 md:max-w-lg">
                <Label htmlFor="inspect-note">Catatan pemeriksaan</Label>
                <Input id="inspect-note" value={data.note} onChange={(e) => setData('note', e.target.value)} />
            </div>
            <div>
                <Button disabled={processing} onClick={() => post(route('logistics.documents.inspect', documentId), { preserveScroll: true })}>
                    {processing ? <LoaderCircle className="animate-spin" /> : <CheckCircle2 />} Simpan hasil & posting
                </Button>
            </div>
        </section>
    );
}

function ApproveIssuePanel({ documentId, lines }: { documentId: number; lines: DocumentLine[] }) {
    const { data, setData, post, processing, errors } = useForm({
        note: '',
        approved: Object.fromEntries(lines.map((line) => [line.id, String(line.quantity)])) as Record<number, string>,
    });
    const errorBag = errors as Record<string, string>;

    return (
        <section className="grid gap-3 rounded-xl border border-sky-300 p-5">
            <div>
                <h2 className="font-semibold">Persetujuan permintaan</h2>
                <p className="text-muted-foreground text-sm">Jumlah disetujui boleh dikurangi (0 = tidak disetujui untuk barang tersebut).</p>
            </div>
            <InputError message={errorBag.status ?? errorBag.approved} />
            {lines.map((line) => (
                <div key={line.id} className="grid items-end gap-3 rounded-lg border p-3 md:grid-cols-12">
                    <div className="md:col-span-6">
                        <p className="font-medium">{line.item_name}</p>
                        <p className="text-muted-foreground text-xs">
                            Diminta {qty(line.quantity)} {line.unit}
                            {line.note && ` · ${line.note}`}
                        </p>
                    </div>
                    <div className="grid gap-1 md:col-span-3">
                        <Label className="text-xs">Disetujui</Label>
                        <Input
                            type="number"
                            min="0"
                            max={line.quantity}
                            step="any"
                            value={data.approved[line.id]}
                            onChange={(e) => setData('approved', { ...data.approved, [line.id]: e.target.value })}
                            aria-label="Jumlah disetujui"
                        />
                        <InputError message={errorBag[`approved.${line.id}`]} />
                    </div>
                </div>
            ))}
            <div className="grid gap-1.5 md:max-w-lg">
                <Label htmlFor="approve-note">Catatan</Label>
                <Input id="approve-note" value={data.note} onChange={(e) => setData('note', e.target.value)} />
            </div>
            <div>
                <Button disabled={processing} onClick={() => post(route('logistics.documents.approve', documentId), { preserveScroll: true })}>
                    {processing ? <LoaderCircle className="animate-spin" /> : <CheckCircle2 />} Setujui
                </Button>
            </div>
        </section>
    );
}

function PreparePanel({
    document,
    lines,
    options,
    lots,
}: {
    document: Detail;
    lines: DocumentLine[];
    options: { warehouses: Option[] };
    lots: LotOption[];
}) {
    const { data, setData, post, processing, errors } = useForm({
        warehouse_id: String(document.warehouse_id ?? options.warehouses[0]?.id ?? ''),
        note: '',
        picks: Object.fromEntries(
            lines.map((line) => [line.id, { quantity: String(line.approved_quantity ?? line.quantity), lot_id: '' as number | '' }]),
        ) as Record<number, { quantity: string; lot_id: number | '' }>,
    });
    const errorBag = errors as Record<string, string>;
    const changeWarehouse = (value: string) => {
        setData((current) => ({
            ...current,
            warehouse_id: value,
            picks: Object.fromEntries(Object.entries(current.picks).map(([id, pick]) => [id, { ...pick, lot_id: '' as const }])),
        }));
        router.reload({ only: ['lots'], data: { warehouse_id: value } });
    };

    return (
        <section className="grid gap-3 rounded-xl border border-sky-300 p-5">
            <div>
                <h2 className="font-semibold">Siapkan & keluarkan barang</h2>
                <p className="text-muted-foreground text-sm">
                    Batch kosong = otomatis kedaluwarsa terdekat lebih dulu (FEFO). Batch kedaluwarsa tidak dikeluarkan otomatis.
                </p>
            </div>
            <div className="grid gap-1.5 md:max-w-xs">
                <Label htmlFor="prepare-wh">Gudang</Label>
                <NativeSelect id="prepare-wh" value={data.warehouse_id} onChange={(e) => changeWarehouse(e.target.value)}>
                    {options.warehouses.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </NativeSelect>
                <InputError message={errorBag.warehouse_id} />
            </div>
            <InputError message={errorBag.lines ?? errorBag.picks} />
            {lines.map((line, index) => (
                <div key={line.id} className="grid items-end gap-3 rounded-lg border p-3 md:grid-cols-12">
                    <div className="md:col-span-4">
                        <p className="font-medium">{line.item_name}</p>
                        <p className="text-muted-foreground text-xs">
                            Disetujui {qty(line.approved_quantity)} {line.unit}
                        </p>
                    </div>
                    <div className="grid gap-1 md:col-span-2">
                        <Label className="text-xs">Keluar</Label>
                        <Input
                            type="number"
                            min="0"
                            step="any"
                            value={data.picks[line.id].quantity}
                            onChange={(e) => setData('picks', { ...data.picks, [line.id]: { ...data.picks[line.id], quantity: e.target.value } })}
                            aria-label="Jumlah keluar"
                        />
                        <InputError message={errorBag[`picks.${line.id}.quantity`] ?? errorBag[`lines.${index}.quantity`]} />
                    </div>
                    <div className="grid gap-1 md:col-span-6">
                        <Label className="text-xs">Batch</Label>
                        <LotSelect
                            lots={lots}
                            itemId={line.item_id}
                            value={data.picks[line.id].lot_id}
                            onChange={(value) => setData('picks', { ...data.picks, [line.id]: { ...data.picks[line.id], lot_id: value } })}
                        />
                    </div>
                </div>
            ))}
            <div className="grid gap-1.5 md:max-w-lg">
                <Label htmlFor="prepare-note">Catatan</Label>
                <Input id="prepare-note" value={data.note} onChange={(e) => setData('note', e.target.value)} />
            </div>
            <div>
                <Button disabled={processing} onClick={() => post(route('logistics.documents.prepare', document.id), { preserveScroll: true })}>
                    {processing ? <LoaderCircle className="animate-spin" /> : <PackageCheck />} Keluarkan barang
                </Button>
            </div>
        </section>
    );
}

type Found = { item_id: number | ''; counted: string; batch_no: string; expiry_date: string; serial_no: string; note: string };

function CountPanel({ documentId, lines, items }: { documentId: number; lines: DocumentLine[]; items: ItemOption[] }) {
    const { data, setData, post, processing, errors, transform } = useForm({
        submit: false,
        counts: Object.fromEntries(
            lines.map((line) => [line.id, { counted: line.accepted_quantity === null ? '' : String(line.accepted_quantity), note: line.note ?? '' }]),
        ) as Record<number, { counted: string; note: string }>,
        found: [] as Found[],
    });
    const errorBag = errors as Record<string, string>;
    const save = (submit: boolean) => {
        transform((current) => ({ ...current, submit }));
        post(route('logistics.documents.count', documentId), { preserveScroll: true, onSuccess: () => setData('found', []) });
    };
    const counted = Object.values(data.counts).filter((count) => count.counted !== '').length;

    return (
        <section className="grid gap-3 rounded-xl border border-amber-300 p-5">
            <div>
                <h2 className="font-semibold">Hasil hitung fisik</h2>
                <p className="text-muted-foreground text-sm">
                    {counted} dari {lines.length} baris terisi. Selisih wajib diberi keterangan. Simpan berkala; ajukan setelah semua terisi.
                </p>
            </div>
            <InputError message={errorBag.counts ?? errorBag.status} />
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr className="border-b">
                            <th className="py-2 pr-3 font-medium">Barang & batch</th>
                            <th className="py-2 pr-3 text-right font-medium">Sistem</th>
                            <th className="py-2 pr-3 font-medium">Fisik</th>
                            <th className="py-2 pr-3 text-right font-medium">Selisih</th>
                            <th className="py-2 font-medium">Keterangan selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((line) => {
                            const value = data.counts[line.id];
                            const diff = value.counted === '' ? null : Number(value.counted) - (line.system_quantity ?? 0);

                            return (
                                <tr key={line.id} className="border-b align-top last:border-0">
                                    <td className="py-2 pr-3">
                                        <span className="font-medium">{line.item_name}</span>
                                        <span className="text-muted-foreground block text-xs">{lotLabel(line) || 'Tanpa batch'}</span>
                                    </td>
                                    <td className="py-2 pr-3 text-right font-mono">
                                        {qty(line.system_quantity)} {line.unit}
                                    </td>
                                    <td className="w-32 py-2 pr-3">
                                        <Input
                                            type="number"
                                            min="0"
                                            step="any"
                                            value={value.counted}
                                            onChange={(e) => setData('counts', { ...data.counts, [line.id]: { ...value, counted: e.target.value } })}
                                            aria-label={`Hasil hitung ${line.item_name}`}
                                        />
                                    </td>
                                    <td
                                        className={cn(
                                            'py-2 pr-3 text-right font-mono',
                                            diff !== null && Math.abs(diff) > 0.0005 && 'font-semibold text-red-700 dark:text-red-400',
                                        )}
                                    >
                                        {diff === null ? '—' : `${diff > 0 ? '+' : ''}${qty(diff)}`}
                                    </td>
                                    <td className="py-2">
                                        <Input
                                            value={value.note}
                                            onChange={(e) => setData('counts', { ...data.counts, [line.id]: { ...value, note: e.target.value } })}
                                            aria-label={`Keterangan ${line.item_name}`}
                                        />
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <div className="grid gap-2">
                <div className="flex items-center justify-between">
                    <h3 className="text-sm font-medium">Barang ditemukan yang tidak ada di daftar</h3>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            setData('found', [...data.found, { item_id: '', counted: '', batch_no: '', expiry_date: '', serial_no: '', note: '' }])
                        }
                    >
                        Tambah
                    </Button>
                </div>
                {data.found.map((found, index) => {
                    const update = (changes: Partial<Found>) =>
                        setData(
                            'found',
                            data.found.map((item, i) => (i === index ? { ...item, ...changes } : item)),
                        );

                    return (
                        <div key={index} className="grid gap-2 rounded-lg border p-3 md:grid-cols-12">
                            <div className="md:col-span-4">
                                <ItemSelect items={items} value={found.item_id} onChange={(value) => update({ item_id: value })} />
                                <InputError message={errorBag[`found.${index}.item_id`]} />
                            </div>
                            <Input
                                className="md:col-span-2"
                                type="number"
                                min="0"
                                step="any"
                                placeholder="Jumlah"
                                value={found.counted}
                                onChange={(e) => update({ counted: e.target.value })}
                                aria-label="Jumlah ditemukan"
                            />
                            <Input
                                className="md:col-span-2"
                                placeholder="Batch"
                                value={found.batch_no}
                                onChange={(e) => update({ batch_no: e.target.value })}
                                aria-label="Batch"
                            />
                            <Input
                                className="md:col-span-2"
                                type="date"
                                value={found.expiry_date}
                                onChange={(e) => update({ expiry_date: e.target.value })}
                                aria-label="Kedaluwarsa"
                            />
                            <Input
                                className="md:col-span-2"
                                placeholder="Keterangan"
                                value={found.note}
                                onChange={(e) => update({ note: e.target.value })}
                                aria-label="Keterangan"
                            />
                        </div>
                    );
                })}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" disabled={processing} onClick={() => save(false)}>
                    Simpan hitung
                </Button>
                <Button disabled={processing} onClick={() => save(true)}>
                    {processing ? <LoaderCircle className="animate-spin" /> : <Send />} Simpan & ajukan pengesahan
                </Button>
            </div>
        </section>
    );
}

function UploadForm({ documentId, kinds }: { documentId: number; kinds: Record<string, string> }) {
    const { data, setData, post, processing, errors } = useForm({ file: null as File | null, kind: Object.keys(kinds)[0] });

    return (
        <form
            className="flex flex-wrap items-center gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                post(route('logistics.documents.files.store', documentId), {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: () => setData('file', null),
                });
            }}
        >
            <NativeSelect value={data.kind} onChange={(e) => setData('kind', e.target.value)} aria-label="Jenis bukti" className="w-44">
                {Object.entries(kinds).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </NativeSelect>
            <Input
                type="file"
                accept=".pdf,image/png,image/jpeg"
                className="w-52"
                aria-label="Berkas"
                onChange={(e) => setData('file', e.target.files?.[0] ?? null)}
            />
            <Button type="submit" size="sm" variant="outline" disabled={processing || !data.file}>
                <Upload /> Unggah
            </Button>
            <InputError message={errors.file} />
        </form>
    );
}

function HandoverDialog({ documentId, onClose }: { documentId: number; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ recipient_name: '' });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        post(route('logistics.documents.confirm', documentId), { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Catat serah terima</DialogTitle>
                        <DialogDescription>
                            Gunakan bila penerima menandatangani bukti pengeluaran fisik. Pemohon juga dapat mengonfirmasi sendiri di aplikasi.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="recipient_name">Nama penerima</Label>
                        <Input id="recipient_name" value={data.recipient_name} onChange={(e) => setData('recipient_name', e.target.value)} required />
                        <InputError message={errors.recipient_name} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <ClipboardCheck />} Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
