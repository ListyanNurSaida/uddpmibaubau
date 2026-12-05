import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import { type AllocationRow, type TimelineEvent } from '@/types/distribution';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';

const requestTones: Record<string, StatusTone> = {
    pending_verification: 'warning',
    submitted: 'info',
    verified: 'info',
    approved: 'success',
    partially_fulfilled: 'warning',
    fulfilled: 'success',
    closed: 'neutral',
    rejected: 'danger',
    cancelled: 'neutral',
};

export function RequestStatusBadge({ status, label }: { status: string; label: string }) {
    return <StatusBadge label={label} tone={requestTones[status] ?? 'neutral'} />;
}

const urgencyTones: Record<string, StatusTone> = { routine: 'neutral', urgent: 'warning', emergency: 'danger' };

export function UrgencyBadge({ urgency, label }: { urgency: string; label: string }) {
    return <StatusBadge label={label} tone={urgencyTones[urgency] ?? 'neutral'} />;
}

const hospitalTones: Record<string, StatusTone> = { dispatched: 'info', received: 'info', used: 'success', returned: 'warning', discarded: 'danger' };

export function HospitalStatusBadge({ status, label }: { status: string | null; label: string | null }) {
    if (!status || !label) {
        return null;
    }

    return <StatusBadge label={label} tone={hospitalTones[status] ?? 'neutral'} />;
}

export function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm break-words">{children || '—'}</dd>
        </div>
    );
}

const eventLabels: Record<string, string> = {
    created: 'Permintaan dibuat',
    verify: 'Diverifikasi',
    approve: 'Disetujui',
    reject: 'Ditolak',
    cancel: 'Dibatalkan',
    close: 'Ditutup',
    hospital_set: 'Rumah sakit ditetapkan',
    allocated: 'Kantong dialokasikan',
    allocation_cancelled: 'Alokasi dibatalkan',
    dispatched: 'Serah terima kantong',
    hospital_received: 'RS: diterima',
    hospital_used: 'RS: digunakan',
    hospital_returned: 'RS: dikembalikan',
    hospital_discarded: 'RS: dimusnahkan',
    return_received: 'UDD: retur diterima',
    communication_queued: 'Pesan penerima: antre',
    communication_sending: 'Pesan penerima: mengirim',
    communication_sent: 'Pesan penerima: terkirim',
    communication_failed: 'Pesan penerima: gagal',
    status: 'Status pemenuhan diperbarui',
};

export function RequestTimeline({ events }: { events: TimelineEvent[] }) {
    if (events.length === 0) {
        return <p className="text-muted-foreground text-sm">Belum ada riwayat.</p>;
    }

    return (
        <ol className="relative grid gap-4 border-l pl-5">
            {events.map((event) => (
                <li key={event.id} className="relative grid gap-0.5 text-sm">
                    <span
                        className="bg-primary absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-white dark:ring-neutral-950"
                        aria-hidden="true"
                    />
                    <span className="font-medium">{eventLabels[event.event] ?? event.event}</span>
                    <span className="text-muted-foreground text-xs">
                        {formatDateTime(event.created_at)}
                        {(event.user || event.actor_label) && ` · ${event.user ?? event.actor_label}`}
                    </span>
                    {event.note && <span className="text-muted-foreground">{event.note}</span>}
                </li>
            ))}
        </ol>
    );
}

export const hospitalStatusLabels: Record<string, string> = {
    dispatched: 'Dikirim',
    received: 'Diterima RS',
    used: 'Digunakan (transfusi)',
    returned: 'Dikembalikan ke UDD',
    discarded: 'Dimusnahkan di RS',
};

/**
 * Konfirmasi status kantong di rumah sakit. Petugas UDD wajib menulis sumber
 * informasi (mis. telepon dari bank darah RS); retur/pemusnahan wajib bukti.
 */
export function ConfirmUsageDialog({
    allocation,
    action,
    staff,
    onClose,
}: {
    allocation: AllocationRow;
    action: string;
    staff: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        status: allocation.next_statuses[0] ?? '',
        reason: '',
        evidence: null as File | null,
    });
    const needsEvidence = data.status === 'returned' || data.status === 'discarded';
    const needsReason = staff || needsEvidence;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(action, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Perbarui status kantong di rumah sakit</DialogTitle>
                        <DialogDescription>
                            {allocation.component_number} · {allocation.blood_group}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="hs-status">Status baru</Label>
                        <NativeSelect id="hs-status" value={data.status} onChange={(e) => setData('status', e.target.value)}>
                            {allocation.next_statuses.map((status) => (
                                <option key={status} value={status}>
                                    {hospitalStatusLabels[status] ?? status}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.status} />
                        {data.status === 'used' && (
                            <p className="text-muted-foreground text-xs">
                                Pilih “Digunakan” hanya bila kantong benar-benar telah ditransfusikan kepada pasien.
                            </p>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="hs-reason">{needsEvidence ? 'Alasan *' : staff ? 'Sumber informasi *' : 'Keterangan (opsional)'}</Label>
                        <Textarea
                            id="hs-reason"
                            rows={2}
                            value={data.reason}
                            onChange={(e) => setData('reason', e.target.value)}
                            placeholder={staff && !needsEvidence ? 'Contoh: konfirmasi telepon dari bank darah RS (nama petugas)' : undefined}
                            required={needsReason}
                        />
                        <InputError message={errors.reason} />
                    </div>
                    {needsEvidence && (
                        <div className="grid gap-2">
                            <Label htmlFor="hs-evidence">Bukti (berita acara/foto) *</Label>
                            <Input
                                id="hs-evidence"
                                type="file"
                                accept=".pdf,image/png,image/jpeg"
                                onChange={(e) => setData('evidence', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={errors.evidence} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing || data.status === ''}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <CheckCircle2 />}
                            Simpan status
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
