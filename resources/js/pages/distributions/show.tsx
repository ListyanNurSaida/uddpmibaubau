import {
    ConfirmUsageDialog,
    HospitalStatusBadge,
    Info,
    RequestStatusBadge,
    RequestTimeline,
    UrgencyBadge,
} from '@/components/distribution/request-ui';
import PageHeader from '@/components/shared/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type AllocationRow, type TimelineEvent } from '@/types/distribution';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, FileCheck2, Lock, MessageSquareText, Printer } from 'lucide-react';
import { useState } from 'react';

type IssueDetail = {
    id: number;
    component_id: number;
    component_number: string;
    component_code: string;
    component_name: string;
    blood_group: string;
    volume_ml: number | null;
    expires_at: string;
    compatibility: string;
    compatibility_label: string;
    compatibility_method: string | null;
    compatibility_note: string | null;
    group_override_reason: string | null;
    fefo_override_reason: string | null;
    reserved_by: string | null;
    reserved_at: string | null;
    dispatch_id: number;
    dispatch_number: string;
    dispatched_at: string;
    dispatcher_name: string | null;
    received_by_name: string | null;
    transport_note: string | null;
    has_dispatch_evidence: boolean;
    hospital_status: string;
    hospital_status_label: string;
    hospital_status_at: string | null;
    hospital_status_by: string | null;
    hospital_status_reason: string | null;
    has_hospital_evidence: boolean;
    return_received_at: string | null;
    next_statuses: string[];
    is_notifiable: boolean;
};

type RequestSummary = {
    id: number;
    request_number: string;
    source_label: string;
    status: string;
    status_label: string;
    urgency: string;
    urgency_label: string;
    priority_label: string | null;
    hospital: string;
    ward: string | null;
    needed_at: string | null;
    created_at: string | null;
    created_by: string | null;
    verified_at: string | null;
    verified_by: string | null;
    approved_at: string | null;
    approved_by: string | null;
    requester_name: string;
    requester_relation: string | null;
    requester_phone: string | null;
    patient_reference: string | null;
    patient_initials: string | null;
    patient_blood_group: string | null;
    indication: string | null;
};

type CommunicationLog = {
    id: number;
    channel: string;
    to_masked: string;
    template: string | null;
    usage_status: string;
    status: string;
    status_label: string;
    creator: string | null;
    queued_at: string | null;
    sent_at: string | null;
};

interface Props {
    issue: IssueDetail;
    request_summary: RequestSummary;
    timeline: Array<TimelineEvent & { scope?: string }>;
    request_timeline: TimelineEvent[];
    communications: CommunicationLog[];
    can: {
        view_patient: boolean;
        view_request: boolean;
        print_dispatch: boolean;
        confirm_usage: boolean;
        communicate: boolean;
        view_communications: boolean;
    };
}

export default function DistributionShow({ issue, request_summary, timeline, request_timeline, communications, can }: Props) {
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [showFullRequestTimeline, setShowFullRequestTimeline] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pengeluaran Darah', href: '/distributions' },
        { title: issue.component_number, href: `/distributions/${issue.id}` },
    ];

    const allocationForDialog: AllocationRow = {
        id: issue.id,
        item_id: 0,
        component_id: issue.component_id,
        component_number: issue.component_number,
        blood_group: issue.blood_group,
        expires_at: issue.expires_at,
        status: 'dispatched',
        compatibility: issue.compatibility_label,
        compatibility_method: issue.compatibility_method,
        group_override_reason: issue.group_override_reason,
        fefo_override_reason: issue.fefo_override_reason,
        reserved_by: issue.reserved_by,
        reserved_at: issue.reserved_at ?? issue.dispatched_at,
        dispatch_number: issue.dispatch_number,
        hospital_status: issue.hospital_status,
        hospital_status_label: issue.hospital_status_label,
        hospital_status_at: issue.hospital_status_at,
        hospital_status_by: issue.hospital_status_by,
        hospital_status_reason: issue.hospital_status_reason,
        has_hospital_evidence: issue.has_hospital_evidence,
        return_received_at: issue.return_received_at,
        cancelled_reason: null,
        next_statuses: issue.next_statuses,
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Jejak Pengeluaran ${issue.component_number}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`${issue.component_number} · ${issue.component_code}`}
                    description={`${request_summary.hospital} · Permintaan ${request_summary.request_number} · Diserahkan ${formatDateTime(issue.dispatched_at)}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('distributions.index')}>
                                    <ArrowLeft /> Daftar Pengeluaran
                                </Link>
                            </Button>
                            {can.view_request && (
                                <Button variant="outline" asChild>
                                    <Link href={route('requests.show', request_summary.id)}>Lihat Permintaan</Link>
                                </Button>
                            )}
                            {can.print_dispatch && (
                                <Button variant="outline" asChild>
                                    <Link href={route('dispatches.show', issue.dispatch_id)}>
                                        <Printer /> Surat Serah Terima
                                    </Link>
                                </Button>
                            )}
                            {can.confirm_usage && issue.next_statuses.length > 0 && (
                                <Button variant="outline" onClick={() => setConfirmOpen(true)}>
                                    <CheckCircle2 /> Perbarui Status RS
                                </Button>
                            )}
                            {can.communicate && (
                                <Button asChild>
                                    <Link href={route('communications.create', request_summary.id)}>
                                        <MessageSquareText /> Kirim WhatsApp / SMS
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {!issue.is_notifiable && (
                    <Alert>
                        <MessageSquareText className="size-4" />
                        <AlertTitle>Komunikasi WhatsApp/SMS belum memenuhi syarat</AlertTitle>
                        <AlertDescription>
                            Pesan ke penerima/keluarga hanya dapat dikirim apabila rumah sakit telah mengonfirmasi darah berstatus{' '}
                            <strong>Diterima RS</strong> atau <strong>Digunakan/ditransfusikan</strong>. Status saat ini:{' '}
                            <strong>{issue.hospital_status_label}</strong>.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="grid content-start gap-4 rounded-xl border p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">Unit Darah &amp; Serah Terima</h2>
                            <HospitalStatusBadge status={issue.hospital_status} label={issue.hospital_status_label} />
                        </div>
                        <dl className="grid grid-cols-2 gap-3">
                            <Info label="No. Kantong">
                                <span className="font-mono font-medium">{issue.component_number}</span>
                            </Info>
                            <Info label="Komponen &amp; Golongan">
                                {issue.component_code} — {issue.component_name} ({issue.blood_group})
                            </Info>
                            <Info label="Kecocokan / Metode">
                                {issue.compatibility_label}
                                {issue.compatibility_method ? ` (${issue.compatibility_method})` : ''}
                            </Info>
                            <Info label="Kedaluwarsa Kantong">{formatDateTime(issue.expires_at)}</Info>
                            <Info label="No. Serah Terima">
                                <span className="font-mono">{issue.dispatch_number}</span>
                            </Info>
                            <Info label="Waktu Penyerahan">{formatDateTime(issue.dispatched_at)}</Info>
                            <Info label="Petugas Penyerah">{issue.dispatcher_name}</Info>
                            <Info label="Penerima di RS">{issue.received_by_name}</Info>
                            <Info label="Alokasi Oleh">
                                {issue.reserved_by ?? '—'}
                                {issue.reserved_at ? ` · ${formatDateTime(issue.reserved_at)}` : ''}
                            </Info>
                            <Info label="Catatan Pengangkutan">{issue.transport_note}</Info>
                        </dl>
                        {issue.group_override_reason && <Info label="Catatan Override Golongan">{issue.group_override_reason}</Info>}
                        {issue.fefo_override_reason && <Info label="Catatan Override FEFO">{issue.fefo_override_reason}</Info>}
                        <div className="flex flex-wrap gap-2 pt-1">
                            {issue.has_dispatch_evidence ? (
                                <Button variant="outline" size="sm" asChild>
                                    <a href={route('dispatches.evidence.show', issue.dispatch_id)} target="_blank" rel="noreferrer">
                                        <FileCheck2 /> Unduh Bukti Serah Terima
                                    </a>
                                </Button>
                            ) : (
                                <Badge variant="outline">Bukti serah terima belum diunggah</Badge>
                            )}
                            {issue.has_hospital_evidence && (
                                <Button variant="outline" size="sm" asChild>
                                    <a href={route('allocations.evidence', issue.id)} target="_blank" rel="noreferrer">
                                        <FileCheck2 /> Unduh Bukti Konfirmasi RS
                                    </a>
                                </Button>
                            )}
                        </div>
                    </section>

                    <section className="grid content-start gap-4 rounded-xl border p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">Persetujuan &amp; Identitas Pasien</h2>
                            <RequestStatusBadge status={request_summary.status} label={request_summary.status_label} />
                        </div>
                        <dl className="grid grid-cols-2 gap-3">
                            <Info label="No. Permintaan">
                                <span className="font-mono">{request_summary.request_number}</span>
                            </Info>
                            <Info label="Urgensi">
                                <UrgencyBadge urgency={request_summary.urgency} label={request_summary.urgency_label} />
                            </Info>
                            <Info label="Rumah Sakit &amp; Ruangan">
                                {request_summary.hospital}
                                {request_summary.ward ? ` · ${request_summary.ward}` : ''}
                            </Info>
                            <Info label="Sumber Permintaan">{request_summary.source_label}</Info>
                            <Info label="Diverifikasi Oleh">
                                {request_summary.verified_by ?? '—'}
                                {request_summary.verified_at ? ` · ${formatDateTime(request_summary.verified_at)}` : ''}
                            </Info>
                            <Info label="Disetujui Oleh">
                                {request_summary.approved_by ?? '—'}
                                {request_summary.approved_at ? ` · ${formatDateTime(request_summary.approved_at)}` : ''}
                            </Info>
                        </dl>

                        <div className="bg-muted/40 grid gap-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-xs font-medium">Data Pasien &amp; Pemohon</span>
                                {!can.view_patient && (
                                    <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                        <Lock className="size-3" /> Dibatasi izin
                                    </span>
                                )}
                            </div>
                            <dl className="grid grid-cols-2 gap-3">
                                <Info label="No. Rekam Medis / Ref.">
                                    <span className="font-mono">{request_summary.patient_reference ?? '—'}</span>
                                </Info>
                                <Info label="Inisial Pasien">{can.view_patient ? request_summary.patient_initials : 'Disembunyikan'}</Info>
                                <Info label="Golongan Pasien">{request_summary.patient_blood_group}</Info>
                                <Info label="Indikasi Klinis">{can.view_patient ? request_summary.indication : 'Disembunyikan'}</Info>
                                <Info label="Pemohon">
                                    {request_summary.requester_name}
                                    {request_summary.requester_relation ? ` (${request_summary.requester_relation})` : ''}
                                </Info>
                                <Info label="Kontak Pemohon">{request_summary.requester_phone}</Info>
                            </dl>
                        </div>
                    </section>

                    <section className="grid content-start gap-4 rounded-xl border p-5">
                        <h2 className="font-semibold">Status Pemakaian &amp; Riwayat Pesan</h2>
                        <dl className="grid gap-3">
                            <Info label="Status Pemakaian Saat Ini">
                                <HospitalStatusBadge status={issue.hospital_status} label={issue.hospital_status_label} />
                            </Info>
                            <Info label="Waktu Konfirmasi RS">
                                {issue.hospital_status_at ? formatDateTime(issue.hospital_status_at) : 'Belum dikonfirmasi'}
                            </Info>
                            <Info label="Dicatat / Dikonfirmasi Oleh">{issue.hospital_status_by}</Info>
                            <Info label="Alasan / Keterangan Status RS">{issue.hospital_status_reason}</Info>
                            {issue.hospital_status === 'returned' && (
                                <Info label="Penerimaan Retur di UDD">
                                    {issue.return_received_at
                                        ? `Diterima kembali ${formatDateTime(issue.return_received_at)}`
                                        : 'Belum diterima di stok UDD'}
                                </Info>
                            )}
                        </dl>

                        <div className="grid gap-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-medium">Komunikasi Penerima</h3>
                                {can.view_communications && (
                                    <Link href={route('communications.index')} className="text-primary text-xs hover:underline">
                                        Buka log pesan
                                    </Link>
                                )}
                            </div>
                            {communications.length === 0 ? (
                                <p className="text-muted-foreground text-xs">Belum ada pesan WhatsApp/SMS terkait kantong ini.</p>
                            ) : (
                                <ul className="grid gap-2 text-xs">
                                    {communications.map((msg) => (
                                        <li key={msg.id} className="rounded-md border p-2">
                                            <div className="flex items-center justify-between gap-2 font-medium">
                                                <span>
                                                    {msg.channel} ke {msg.to_masked}
                                                </span>
                                                <Badge variant="outline">{msg.status_label}</Badge>
                                            </div>
                                            <div className="text-muted-foreground mt-0.5">
                                                {msg.template ?? 'Template'} · {formatDateTime(msg.sent_at ?? msg.queued_at)}
                                                {msg.creator ? ` · oleh ${msg.creator}` : ''}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                </div>

                <section className="grid gap-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="font-semibold">Timeline Lengkap Jejak Unit Darah</h2>
                            <p className="text-muted-foreground text-xs">
                                Urutan kronologis sejak pengajuan permintaan, persetujuan, pengeluaran, konfirmasi rumah sakit, hingga komunikasi
                                penerima.
                            </p>
                        </div>
                        {request_timeline.length > timeline.length && (
                            <Button variant="outline" size="sm" onClick={() => setShowFullRequestTimeline((prev) => !prev)}>
                                {showFullRequestTimeline ? 'Tampilkan Jejak Unit Ini' : `Lihat Semua Event Permintaan (${request_timeline.length})`}
                            </Button>
                        )}
                    </div>
                    <RequestTimeline events={showFullRequestTimeline ? request_timeline : timeline} />
                </section>
            </div>

            {confirmOpen && (
                <ConfirmUsageDialog
                    allocation={allocationForDialog}
                    action={route('allocations.confirm', issue.id)}
                    staff
                    onClose={() => setConfirmOpen(false)}
                />
            )}
        </AppLayout>
    );
}
