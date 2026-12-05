import {
    ConfirmUsageDialog,
    HospitalStatusBadge,
    Info,
    RequestStatusBadge,
    RequestTimeline,
    UrgencyBadge,
} from '@/components/distribution/request-ui';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type AllocationRow, type DispatchRow, type RequestDetail, type TimelineEvent } from '@/types/distribution';
import { Head, router } from '@inertiajs/react';
import { FileText, X } from 'lucide-react';
import { useState } from 'react';

interface Props {
    request: RequestDetail;
    items: Array<{ id: number; component: string; blood_group: string; quantity: number; dispatched: number }>;
    allocations: AllocationRow[];
    dispatches: DispatchRow[];
    timeline: TimelineEvent[];
    can: { cancel: boolean; confirm: boolean };
}

export default function PortalShow({ request, items, allocations, dispatches, timeline, can }: Props) {
    const [confirming, setConfirming] = useState<AllocationRow | null>(null);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Portal Rumah Sakit', href: '/portal' },
        { title: request.request_number, href: `/portal/requests/${request.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={request.request_number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={request.request_number}
                    description={`Diajukan ${formatDateTime(request.created_at)}`}
                    actions={
                        can.cancel && (
                            <Button variant="ghost" className="text-destructive" onClick={() => setCancelOpen(true)}>
                                <X /> Batalkan permintaan
                            </Button>
                        )
                    }
                />
                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <div className="grid content-start gap-4">
                        <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                            <Info label="Status">
                                <RequestStatusBadge status={request.status} label={request.status_label} />
                                {request.closing_reason && <span className="text-muted-foreground mt-1 block text-xs">{request.closing_reason}</span>}
                            </Info>
                            <Info label="Urgensi">
                                <UrgencyBadge urgency={request.urgency} label={request.urgency_label} />
                            </Info>
                            <Info label="Dibutuhkan">{request.needed_at ? formatDateTime(request.needed_at) : null}</Info>
                            <Info label="No. RM / registrasi">
                                <span className="font-mono">{request.patient_reference}</span>
                            </Info>
                            <Info label="Ruang">{request.ward}</Info>
                            <Info label="Pemohon">{request.requester_name}</Info>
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

                        <section className="grid gap-2">
                            <h2 className="font-semibold">Kebutuhan</h2>
                            <ul className="divide-y rounded-xl border text-sm">
                                {items.map((item) => (
                                    <li key={item.id} className="flex flex-wrap justify-between gap-2 px-4 py-3">
                                        <span>
                                            {item.component} · <strong>{item.blood_group}</strong>
                                        </span>
                                        <span className="text-muted-foreground">
                                            Diminta {item.quantity} · dikirim {item.dispatched}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>

                        <section className="grid gap-2">
                            <h2 className="font-semibold">Kantong yang dikirim</h2>
                            {allocations.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Belum ada kantong yang diserahterimakan.</p>
                            ) : (
                                <ul className="divide-y rounded-xl border text-sm">
                                    {allocations.map((allocation) => (
                                        <li key={allocation.id} className="grid gap-1 px-4 py-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono text-xs font-semibold">{allocation.component_number}</span>
                                                <strong>{allocation.blood_group}</strong>
                                                <span className="text-muted-foreground text-xs">ED {formatDate(allocation.expires_at)}</span>
                                                <HospitalStatusBadge status={allocation.hospital_status} label={allocation.hospital_status_label} />
                                                {can.confirm && allocation.next_statuses.length > 0 && (
                                                    <Button size="sm" variant="outline" className="ml-auto" onClick={() => setConfirming(allocation)}>
                                                        Perbarui status
                                                    </Button>
                                                )}
                                            </div>
                                            <p className="text-muted-foreground text-xs">
                                                {allocation.dispatch_number} · kompatibilitas: {allocation.compatibility}
                                                {allocation.hospital_status_at && ` · diperbarui ${formatDateTime(allocation.hospital_status_at)}`}
                                                {allocation.hospital_status_reason && ` — ${allocation.hospital_status_reason}`}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {dispatches.length > 0 && (
                                <p className="text-muted-foreground text-xs">
                                    Serah terima:{' '}
                                    {dispatches
                                        .map((dispatch) => `${dispatch.dispatch_number} (${formatDateTime(dispatch.dispatched_at)})`)
                                        .join(', ')}
                                </p>
                            )}
                        </section>
                    </div>
                    <aside className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Riwayat</h2>
                        <RequestTimeline events={timeline} />
                    </aside>
                </div>
            </div>
            {confirming && (
                <ConfirmUsageDialog
                    allocation={confirming}
                    action={route('portal.allocations.confirm', confirming.id)}
                    staff={false}
                    onClose={() => setConfirming(null)}
                />
            )}
            <ConfirmDialog
                open={cancelOpen}
                onOpenChange={setCancelOpen}
                title="Batalkan permintaan?"
                description="Permintaan yang sudah disetujui UDD hanya dapat dibatalkan dengan menghubungi UDD."
                confirmLabel="Batalkan permintaan"
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) =>
                    router.post(
                        route('portal.requests.cancel', request.id),
                        { reason: reason ?? '' },
                        { onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: () => setCancelOpen(false) },
                    )
                }
            />
        </AppLayout>
    );
}
