import {
    ConfirmUsageDialog,
    HospitalStatusBadge,
    Info,
    RequestStatusBadge,
    RequestTimeline,
    UrgencyBadge,
} from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { ExpiryText } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type AllocationRow, type DispatchRow, type Option, type RequestDetail, type TimelineEvent } from '@/types/distribution';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, ClipboardCheck, FileText, LoaderCircle, MessageSquareText, PackagePlus, Printer, Truck, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Candidate = { id: number; component_number: string; blood_group: string | null; expires_at: string; matches_group: boolean };

type Item = {
    id: number;
    component: string;
    component_type_id: number;
    blood_group: string;
    abo: string | null;
    rh: string | null;
    quantity: number;
    dispatched: number;
    reserved: number;
    crossmatch_required: boolean;
    candidates: Candidate[];
};

interface Props {
    request: RequestDetail;
    items: Item[];
    allocations: AllocationRow[];
    dispatches: DispatchRow[];
    timeline: TimelineEvent[];
    options: { priorities: Option[]; compatibility: Option[]; hospital_statuses: Option[]; policy: string };
    can: Record<'verify' | 'approve' | 'reject' | 'close' | 'allocate' | 'dispatch' | 'confirm' | 'print' | 'setHospital' | 'communicate', boolean>;
    hospitals: Array<{ id: number; name: string }>;
}

type Dialogs = 'verify' | 'approve' | 'reject' | 'close' | 'dispatch' | null;

export default function RequestShow({ request, items, allocations, dispatches, timeline, options, can, hospitals }: Props) {
    const [dialog, setDialog] = useState<Dialogs>(null);
    const [processing, setProcessing] = useState(false);
    const [allocateItem, setAllocateItem] = useState<Item | null>(null);
    const [confirmAllocation, setConfirmAllocation] = useState<AllocationRow | null>(null);
    const [cancelAllocation, setCancelAllocation] = useState<AllocationRow | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const errors = usePage<SharedData & { errors: Record<string, string> }>().props.errors;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Permintaan Darah', href: '/requests' },
        { title: request.request_number, href: `/requests/${request.id}` },
    ];
    const reserved = allocations.filter((allocation) => allocation.status === 'reserved');
    const dispatched = allocations.filter((allocation) => allocation.status === 'dispatched');
    const cancelled = allocations.filter((allocation) => allocation.status === 'cancelled');

    const postAction = (name: string, payload: Record<string, unknown> = {}) =>
        router.post(route(name, request.id), payload as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setDialog(null),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={request.request_number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={request.request_number}
                    description={`${request.source_label} · ${request.hospital ?? 'RS belum ditetapkan'} · masuk ${formatDateTime(request.created_at)}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.communicate && (
                                <Button variant="outline" asChild>
                                    <Link href={route('communications.create', request.id)}>
                                        <MessageSquareText /> Kirim pemberitahuan
                                    </Link>
                                </Button>
                            )}
                            {can.verify && (
                                <Button onClick={() => setDialog('verify')}>
                                    <ClipboardCheck /> Verifikasi
                                </Button>
                            )}
                            {can.approve && (
                                <Button onClick={() => setDialog('approve')} disabled={request.hospital_id === null}>
                                    <CheckCircle2 /> Setujui
                                </Button>
                            )}
                            {can.close && (
                                <Button variant="outline" onClick={() => setDialog('close')}>
                                    Tutup permintaan
                                </Button>
                            )}
                            {can.reject && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setDialog('reject')}>
                                    <Ban /> Tolak
                                </Button>
                            )}
                        </div>
                    }
                />

                {errors.request && <p className="text-destructive rounded-lg border border-red-300 px-4 py-2 text-sm">{errors.request}</p>}

                {can.setHospital && <SetHospital requestId={request.id} hospitalName={request.hospital_name} hospitals={hospitals} />}

                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <div className="grid content-start gap-4">
                        <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                            <Info label="Status">
                                <RequestStatusBadge status={request.status} label={request.status_label} />
                                {request.closing_reason && <span className="text-muted-foreground mt-1 block text-xs">{request.closing_reason}</span>}
                            </Info>
                            <Info label="Urgensi / prioritas">
                                <span className="flex flex-wrap items-center gap-1.5">
                                    <UrgencyBadge urgency={request.urgency} label={request.urgency_label} />
                                    {request.priority_label && (
                                        <span className="text-muted-foreground text-xs">Prioritas {request.priority_label}</span>
                                    )}
                                </span>
                            </Info>
                            <Info label="Dibutuhkan">{request.needed_at ? formatDateTime(request.needed_at) : null}</Info>
                            <Info label="No. RM / registrasi">
                                <span className="font-mono">{request.patient_reference}</span>
                            </Info>
                            <Info label="Pasien">
                                {[
                                    request.patient_initials,
                                    request.patient_gender,
                                    request.patient_blood_group && `gol. ${request.patient_blood_group}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </Info>
                            <Info label="Ruang">{request.ward}</Info>
                            <Info label="Pemohon">
                                {request.requester_name}
                                {request.requester_relation && <span className="text-muted-foreground"> ({request.requester_relation})</span>}
                            </Info>
                            <Info label="Telepon">{request.requester_phone}</Info>
                            <Info label="Rumah sakit">{request.hospital}</Info>
                            <div className="md:col-span-3">
                                <Info label="Indikasi klinis">{request.indication}</Info>
                            </div>
                            {request.notes && (
                                <div className="md:col-span-3">
                                    <Info label="Catatan">{request.notes}</Info>
                                </div>
                            )}
                            {request.attachments.length > 0 && (
                                <div className="flex flex-wrap gap-2 md:col-span-3">
                                    {request.attachments.map((attachment) => (
                                        <a
                                            key={attachment.id}
                                            href={route('requests.attachments.show', attachment.id)}
                                            className="bg-muted inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs hover:underline"
                                        >
                                            <FileText className="size-3.5" /> {attachment.name}
                                        </a>
                                    ))}
                                </div>
                            )}
                        </dl>

                        <section className="grid gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Kebutuhan & alokasi kantong</h2>
                                <span className="text-muted-foreground text-xs">Kebijakan pengambilan: {options.policy}</span>
                            </div>
                            {items.map((item) => {
                                const itemAllocations = allocations.filter(
                                    (allocation) => allocation.item_id === item.id && allocation.status !== 'cancelled',
                                );
                                const remaining = item.quantity - item.dispatched - item.reserved;

                                return (
                                    <div key={item.id} className="grid gap-3 rounded-xl border p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="font-medium">
                                                    {item.component} · <span className="font-semibold">{item.blood_group}</span>
                                                </p>
                                                <p className="text-muted-foreground text-xs">
                                                    Diminta {item.quantity} · dialokasikan {item.reserved} · terkirim {item.dispatched}
                                                    {!item.crossmatch_required && ' · uji silang tidak diwajibkan (pengaturan master data)'}
                                                </p>
                                            </div>
                                            {can.allocate && remaining > 0 && (
                                                <Button size="sm" variant="outline" onClick={() => setAllocateItem(item)}>
                                                    <PackagePlus /> Alokasikan kantong
                                                </Button>
                                            )}
                                        </div>
                                        {itemAllocations.length > 0 && (
                                            <ul className="divide-y rounded-lg border text-sm">
                                                {itemAllocations.map((allocation) => (
                                                    <AllocationLine
                                                        key={allocation.id}
                                                        allocation={allocation}
                                                        selectable={can.dispatch && allocation.status === 'reserved'}
                                                        checked={selected.includes(allocation.id)}
                                                        onCheck={(checked) =>
                                                            setSelected(
                                                                checked
                                                                    ? [...selected, allocation.id]
                                                                    : selected.filter((id) => id !== allocation.id),
                                                            )
                                                        }
                                                        onCancel={
                                                            can.allocate && allocation.status === 'reserved'
                                                                ? () => setCancelAllocation(allocation)
                                                                : undefined
                                                        }
                                                        onConfirm={
                                                            can.confirm && allocation.next_statuses.length > 0
                                                                ? () => setConfirmAllocation(allocation)
                                                                : undefined
                                                        }
                                                    />
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                );
                            })}

                            {can.dispatch && reserved.length > 0 && (
                                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-dashed p-4">
                                    <p className="text-sm">
                                        {selected.length > 0
                                            ? `${selected.length} kantong dipilih untuk diserahkan.`
                                            : 'Centang kantong yang diserahkan ke kurir/petugas RS.'}
                                    </p>
                                    <Button size="sm" onClick={() => setDialog('dispatch')} disabled={selected.length === 0}>
                                        <Truck /> Serah terima
                                    </Button>
                                    {selected.length !== reserved.length && (
                                        <Button size="sm" variant="ghost" onClick={() => setSelected(reserved.map((allocation) => allocation.id))}>
                                            Pilih semua ({reserved.length})
                                        </Button>
                                    )}
                                </div>
                            )}
                            {can.allocate && request.hospital_id === null && (
                                <p className="text-sm text-amber-700 dark:text-amber-300">Tetapkan rumah sakit terdaftar sebelum serah terima.</p>
                            )}
                            {cancelled.length > 0 && (
                                <details className="text-sm">
                                    <summary className="text-muted-foreground cursor-pointer">Alokasi dibatalkan ({cancelled.length})</summary>
                                    <ul className="mt-2 grid gap-1">
                                        {cancelled.map((allocation) => (
                                            <li key={allocation.id} className="text-muted-foreground">
                                                <span className="font-mono text-xs">{allocation.component_number}</span> —{' '}
                                                {allocation.cancelled_reason}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </section>

                        {dispatches.length > 0 && (
                            <section className="grid gap-2">
                                <h2 className="font-semibold">Serah terima</h2>
                                <ul className="divide-y rounded-xl border text-sm">
                                    {dispatches.map((dispatch) => (
                                        <li key={dispatch.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                                            <span>
                                                <span className="font-mono text-xs font-semibold">{dispatch.dispatch_number}</span>
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {formatDateTime(dispatch.dispatched_at)} · diterima {dispatch.received_by_name}
                                                    {dispatch.dispatcher && ` · oleh ${dispatch.dispatcher}`}
                                                </span>
                                                {!dispatch.has_evidence && (
                                                    <span className="ml-2 text-xs text-amber-700 dark:text-amber-300">
                                                        Bukti bertanda tangan belum diunggah
                                                    </span>
                                                )}
                                            </span>
                                            {can.print && (
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={route('dispatches.show', dispatch.id)}>
                                                        <Printer /> Dokumen
                                                    </Link>
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                                {dispatched.length > 0 && (
                                    <p className="text-muted-foreground text-xs">
                                        Kantong terkirim berstatus “Dikirim” sampai rumah sakit mengonfirmasi penerimaan dan penggunaan. Distribusi
                                        tidak sama dengan transfusi.
                                    </p>
                                )}
                            </section>
                        )}
                    </div>

                    <aside className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Riwayat</h2>
                        <RequestTimeline events={timeline} />
                    </aside>
                </div>
            </div>

            {dialog === 'verify' && (
                <VerifyDialog
                    requestId={request.id}
                    priorities={options.priorities}
                    defaultPriority={request.urgency === 'emergency' ? 'critical' : request.urgency === 'urgent' ? 'high' : 'normal'}
                    onClose={() => setDialog(null)}
                />
            )}
            <ConfirmDialog
                open={dialog === 'approve'}
                onOpenChange={(open) => !open && setDialog(null)}
                title="Setujui permintaan?"
                description="Setelah disetujui, kantong dapat dialokasikan. Persetujuan tidak mengurangi stok."
                confirmLabel="Setujui"
                processing={processing}
                onConfirm={() => postAction('requests.approve')}
            />
            <ConfirmDialog
                open={dialog === 'reject'}
                onOpenChange={(open) => !open && setDialog(null)}
                title="Tolak permintaan"
                description="Alasan penolakan tercatat di riwayat dan terlihat oleh rumah sakit. Kantong yang sudah dialokasikan dikembalikan ke stok."
                confirmLabel="Tolak permintaan"
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) => postAction('requests.reject', { reason })}
            />
            <ConfirmDialog
                open={dialog === 'close'}
                onOpenChange={(open) => !open && setDialog(null)}
                title="Tutup permintaan"
                description="Gunakan bila sisa kebutuhan tidak lagi diperlukan. Alokasi yang belum dikirim dibatalkan."
                confirmLabel="Tutup"
                requireReason
                processing={processing}
                onConfirm={(reason) => postAction('requests.close', { reason })}
            />
            {dialog === 'dispatch' && (
                <DispatchDialog
                    requestId={request.id}
                    hospital={request.hospital}
                    allocations={reserved.filter((allocation) => selected.includes(allocation.id))}
                    onClose={() => setDialog(null)}
                    onDone={() => setSelected([])}
                />
            )}
            {allocateItem && (
                <AllocateDialog
                    item={allocateItem}
                    compatibility={options.compatibility}
                    policy={options.policy}
                    onClose={() => setAllocateItem(null)}
                />
            )}
            {confirmAllocation && (
                <ConfirmUsageDialog
                    allocation={confirmAllocation}
                    action={route('allocations.confirm', confirmAllocation.id)}
                    staff
                    onClose={() => setConfirmAllocation(null)}
                />
            )}
            <ConfirmDialog
                open={cancelAllocation !== null}
                onOpenChange={(open) => !open && setCancelAllocation(null)}
                title={`Batalkan alokasi ${cancelAllocation?.component_number ?? ''}`}
                description="Kantong dikembalikan menjadi tersedia di stok."
                confirmLabel="Batalkan alokasi"
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) =>
                    cancelAllocation &&
                    router.delete(route('allocations.destroy', cancelAllocation.id), {
                        data: { reason },
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                        onSuccess: () => setCancelAllocation(null),
                    })
                }
            />
        </AppLayout>
    );
}

function AllocationLine({
    allocation,
    selectable,
    checked,
    onCheck,
    onCancel,
    onConfirm,
}: {
    allocation: AllocationRow;
    selectable: boolean;
    checked: boolean;
    onCheck: (checked: boolean) => void;
    onCancel?: () => void;
    onConfirm?: () => void;
}) {
    return (
        <li className="grid gap-1 px-3 py-2.5">
            <div className="flex flex-wrap items-center gap-2">
                {selectable && (
                    <Checkbox
                        checked={checked}
                        onCheckedChange={(value) => onCheck(value === true)}
                        aria-label={`Pilih ${allocation.component_number}`}
                    />
                )}
                <Link href={route('stock.components.show', allocation.component_id)} className="font-mono text-xs font-semibold hover:underline">
                    {allocation.component_number}
                </Link>
                <span className="font-semibold">{allocation.blood_group}</span>
                <span className="text-muted-foreground text-xs">
                    ED <ExpiryText iso={allocation.expires_at} nearDays={3} />
                </span>
                {allocation.status === 'reserved' ? (
                    <span className="rounded bg-sky-100 px-1.5 text-xs text-sky-800 dark:bg-sky-950 dark:text-sky-200">Dialokasikan</span>
                ) : (
                    <HospitalStatusBadge status={allocation.hospital_status} label={allocation.hospital_status_label} />
                )}
                <span className="ml-auto flex gap-1">
                    {onConfirm && (
                        <Button size="sm" variant="ghost" onClick={onConfirm}>
                            Perbarui status RS
                        </Button>
                    )}
                    {onCancel && (
                        <Button size="sm" variant="ghost" className="text-destructive" onClick={onCancel}>
                            <X /> Batalkan
                        </Button>
                    )}
                </span>
            </div>
            <p className="text-muted-foreground text-xs">
                Kompatibilitas: {allocation.compatibility}
                {allocation.compatibility_method && ` (${allocation.compatibility_method})`} · {allocation.reserved_by} ·{' '}
                {formatDateTime(allocation.reserved_at)}
                {allocation.dispatch_number && ` · ${allocation.dispatch_number}`}
            </p>
            {allocation.group_override_reason && (
                <p className="text-xs text-amber-700 dark:text-amber-300">Golongan berbeda: {allocation.group_override_reason}</p>
            )}
            {allocation.fefo_override_reason && (
                <p className="text-xs text-amber-700 dark:text-amber-300">Di luar urutan FEFO: {allocation.fefo_override_reason}</p>
            )}
            {allocation.hospital_status_at && (
                <p className="text-muted-foreground text-xs">
                    Status RS diperbarui {formatDateTime(allocation.hospital_status_at)}
                    {allocation.hospital_status_by && ` oleh ${allocation.hospital_status_by}`}
                    {allocation.hospital_status_reason && ` — ${allocation.hospital_status_reason}`}
                    {allocation.has_hospital_evidence && (
                        <>
                            {' · '}
                            <a href={route('allocations.evidence', allocation.id)} className="text-primary underline" target="_blank" rel="noopener">
                                bukti
                            </a>
                        </>
                    )}
                </p>
            )}
            {allocation.hospital_status === 'returned' && !allocation.return_received_at && (
                <p className="text-xs text-amber-700 dark:text-amber-300">
                    RS menyatakan dikembalikan — terima fisik kantong melalui tombol Retur di halaman kantong.
                </p>
            )}
        </li>
    );
}

function VerifyDialog({
    requestId,
    priorities,
    defaultPriority,
    onClose,
}: {
    requestId: number;
    priorities: Option[];
    defaultPriority: string;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({ priority: defaultPriority, note: '' });
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('requests.verify', requestId), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Verifikasi permintaan</DialogTitle>
                        <DialogDescription>Pastikan identitas RS/pemohon dan dokumen permintaan sesuai SOP sebelum memverifikasi.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="priority">Prioritas</Label>
                        <NativeSelect id="priority" value={data.priority} onChange={(e) => setData('priority', e.target.value)}>
                            {priorities.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.priority} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="verify-note">Catatan verifikasi</Label>
                        <Textarea id="verify-note" rows={2} value={data.note} onChange={(e) => setData('note', e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <ClipboardCheck />} Verifikasi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function AllocateDialog({ item, compatibility, policy, onClose }: { item: Item; compatibility: Option[]; policy: string; onClose: () => void }) {
    const firstMatch = item.candidates.find((candidate) => candidate.matches_group);
    const { data, setData, post, processing, errors } = useForm({
        blood_component_id: firstMatch ? String(firstMatch.id) : '',
        compatibility: item.crossmatch_required ? 'compatible' : 'not_required',
        compatibility_method: '',
        compatibility_note: '',
        group_override_reason: '',
        fefo_override_reason: '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const chosen = item.candidates.find((candidate) => String(candidate.id) === data.blood_component_id);
    const groupMismatch = chosen !== undefined && !chosen.matches_group;
    const outOfOrder = chosen !== undefined && chosen.matches_group && firstMatch !== undefined && chosen.id !== firstMatch.id;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('allocations.store', item.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Alokasikan kantong</DialogTitle>
                        <DialogDescription>
                            {item.component} · {item.blood_group}. Urutan {policy}; kantong golongan berbeda tidak pernah dipilih otomatis.
                        </DialogDescription>
                    </DialogHeader>

                    {item.candidates.length === 0 ? (
                        <p className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                            Tidak ada kantong tersedia (rilis, belum kedaluwarsa) untuk komponen ini.
                        </p>
                    ) : (
                        <fieldset className="grid gap-1.5">
                            <legend className="mb-1 text-sm font-medium">Pilih kantong</legend>
                            {item.candidates.map((candidate, index) => (
                                <label
                                    key={candidate.id}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                                        String(candidate.id) === data.blood_component_id && 'border-primary bg-primary/5',
                                        !candidate.matches_group && 'border-dashed',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="blood_component_id"
                                        value={candidate.id}
                                        checked={String(candidate.id) === data.blood_component_id}
                                        onChange={(e) => setData('blood_component_id', e.target.value)}
                                    />
                                    <span className="font-mono text-xs font-semibold">{candidate.component_number}</span>
                                    <span className="font-semibold">{candidate.blood_group ?? '—'}</span>
                                    <span className="text-muted-foreground text-xs">
                                        ED <ExpiryText iso={candidate.expires_at} nearDays={3} />
                                    </span>
                                    {candidate.matches_group && index === 0 && (
                                        <span className="ml-auto text-xs text-emerald-700 dark:text-emerald-300">Disarankan</span>
                                    )}
                                    {!candidate.matches_group && (
                                        <span className="ml-auto text-xs text-amber-700 dark:text-amber-300">Golongan berbeda</span>
                                    )}
                                </label>
                            ))}
                        </fieldset>
                    )}
                    <InputError message={errorFor('component') ?? errors.blood_component_id} />

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="compatibility">Hasil uji kompatibilitas *</Label>
                            <NativeSelect id="compatibility" value={data.compatibility} onChange={(e) => setData('compatibility', e.target.value)}>
                                {compatibility
                                    .filter((option) => option.value !== 'not_required' || !item.crossmatch_required)
                                    .map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                            </NativeSelect>
                            <InputError message={errors.compatibility} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="compatibility_method">Metode uji {data.compatibility === 'compatible' ? '*' : ''}</Label>
                            <Input
                                id="compatibility_method"
                                value={data.compatibility_method}
                                onChange={(e) => setData('compatibility_method', e.target.value)}
                                placeholder="Sesuai SOP laboratorium"
                            />
                            <InputError message={errors.compatibility_method} />
                        </div>
                    </div>
                    {data.compatibility === 'incompatible' && (
                        <p className="text-destructive text-sm">Kantong dengan hasil inkompatibel tidak dapat dialokasikan.</p>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="compatibility_note">Catatan uji</Label>
                        <Input
                            id="compatibility_note"
                            value={data.compatibility_note}
                            onChange={(e) => setData('compatibility_note', e.target.value)}
                        />
                    </div>
                    {groupMismatch && (
                        <div className="grid gap-2">
                            <Label htmlFor="group_override_reason">Dasar pemberian golongan berbeda *</Label>
                            <Textarea
                                id="group_override_reason"
                                rows={2}
                                value={data.group_override_reason}
                                onChange={(e) => setData('group_override_reason', e.target.value)}
                                placeholder="Contoh: instruksi tertulis dokter penanggung jawab sesuai SOP"
                            />
                            <InputError message={errors.group_override_reason} />
                        </div>
                    )}
                    {outOfOrder && (
                        <div className="grid gap-2">
                            <Label htmlFor="fefo_override_reason">Alasan tidak mengikuti urutan {policy} *</Label>
                            <Textarea
                                id="fefo_override_reason"
                                rows={2}
                                value={data.fefo_override_reason}
                                onChange={(e) => setData('fefo_override_reason', e.target.value)}
                            />
                            <InputError message={errors.fefo_override_reason} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing || data.blood_component_id === '' || data.compatibility === 'incompatible'}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <PackagePlus />} Alokasikan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DispatchDialog({
    requestId,
    hospital,
    allocations,
    onClose,
    onDone,
}: {
    requestId: number;
    hospital: string | null;
    allocations: AllocationRow[];
    onClose: () => void;
    onDone: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        allocation_ids: allocations.map((allocation) => allocation.id),
        received_by_name: '',
        transport_note: '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('dispatches.store', requestId), { onSuccess: onDone });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Serah terima kantong</DialogTitle>
                        <DialogDescription>
                            {allocations.length} kantong untuk {hospital}. Stok berkurang saat serah terima disimpan.
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="bg-muted/50 grid gap-1 rounded-lg p-3 text-sm">
                        {allocations.map((allocation) => (
                            <li key={allocation.id}>
                                <span className="font-mono text-xs font-semibold">{allocation.component_number}</span> · {allocation.blood_group}
                            </li>
                        ))}
                    </ul>
                    <div className="grid gap-2">
                        <Label htmlFor="received_by_name">Diterima oleh (kurir/petugas RS) *</Label>
                        <Input id="received_by_name" value={data.received_by_name} onChange={(e) => setData('received_by_name', e.target.value)} />
                        <InputError message={errors.received_by_name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="transport_note">Catatan pengiriman (wadah, suhu, kendaraan)</Label>
                        <Textarea
                            id="transport_note"
                            rows={2}
                            value={data.transport_note}
                            onChange={(e) => setData('transport_note', e.target.value)}
                        />
                    </div>
                    <InputError message={errorFor('allocation_ids') ?? errorFor('allocations') ?? errorFor('request') ?? errorFor('component')} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Truck />} Simpan serah terima
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SetHospital({
    requestId,
    hospitalName,
    hospitals,
}: {
    requestId: number;
    hospitalName: string | null;
    hospitals: Array<{ id: number; name: string }>;
}) {
    const { data, setData, post, processing, errors } = useForm({ hospital_id: '' });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                post(route('requests.set-hospital', requestId), { preserveScroll: true });
            }}
            className="flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 md:flex-row md:items-end dark:bg-amber-950/40"
        >
            <div className="grid flex-1 gap-1.5">
                <Label htmlFor="set-hospital">Rumah sakit ditulis pemohon: “{hospitalName}”. Tetapkan RS terdaftar:</Label>
                <NativeSelect id="set-hospital" value={data.hospital_id} onChange={(e) => setData('hospital_id', e.target.value)}>
                    <option value="">Pilih…</option>
                    {hospitals.map((hospital) => (
                        <option key={hospital.id} value={hospital.id}>
                            {hospital.name}
                        </option>
                    ))}
                </NativeSelect>
                <InputError message={errors.hospital_id} />
            </div>
            <Button type="submit" disabled={processing || data.hospital_id === ''}>
                Tetapkan
            </Button>
        </form>
    );
}
