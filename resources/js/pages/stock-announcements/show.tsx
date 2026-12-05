import { Info } from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Archive, ArrowLeft, CheckCircle2, Edit3, LoaderCircle, Send, Sparkles, XCircle } from 'lucide-react';
import { useState } from 'react';

type AnnouncementDetail = {
    id: number;
    code: string;
    title: string;
    blood_groups: string[];
    components: Array<{ id: number; code: string; name: string }>;
    target_bags: number | null;
    message: string;
    voluntary_call: string;
    location: string;
    include_schedules: boolean;
    schedules: Array<{ id: number; title: string; location: string | null; starts_at: string | null }>;
    official_contact_label: string | null;
    official_contact_phone: string | null;
    official_contact_whatsapp: string | null;
    starts_at: string | null;
    ends_at: string | null;
    status: string;
    status_label: string;
    is_live: boolean;
    auto_deactivate_when_fulfilled: boolean;
    needs_review_at: string | null;
    fulfilled_at: string | null;
    approval_note: string | null;
    rejection_reason: string | null;
    archive_reason: string | null;
    creator: string | null;
    submitter: string | null;
    submitted_at: string | null;
    approver: string | null;
    approved_at: string | null;
    archiver: string | null;
    archived_at: string | null;
};

type Fulfillment = {
    fulfilled: boolean;
    targets: Array<{ blood_group: string; available: number; target: number; met: boolean }>;
};

type EventRow = {
    id: number;
    action: string;
    from_status: string | null;
    to_status: string | null;
    note: string | null;
    user: string;
    created_at: string | null;
};

interface Props {
    announcement: AnnouncementDetail;
    fulfillment: Fulfillment;
    events: EventRow[];
    can: {
        edit: boolean;
        submit: boolean;
        approve: boolean;
        reject: boolean;
        review: boolean;
        archive: boolean;
        create_publication: boolean;
    };
}

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    pending_approval: 'warning',
    approved: 'success',
    needs_review: 'warning',
    rejected: 'danger',
    expired: 'neutral',
    archived: 'info',
};

const eventLabels: Record<string, string> = {
    created: 'Draf dibuat',
    updated: 'Draf diperbarui',
    submitted: 'Diajukan persetujuan',
    approved: 'Disetujui untuk tayang',
    rejected: 'Ditolak',
    needs_review: 'Ditandai perlu tinjau (kebutuhan terpenuhi)',
    auto_fulfilled: 'Diarsipkan otomatis (kebutuhan terpenuhi)',
    auto_expired: 'Kedaluwarsa otomatis',
    archived: 'Dihentikan / diarsipkan',
    reopened: 'Ditinjau — tetap ditayangkan',
};

export default function StockAnnouncementShow({ announcement, fulfillment, events, can }: Props) {
    const [dialog, setDialog] = useState<'approve' | 'reject' | 'archive' | null>(null);
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pengumuman Kebutuhan Stok', href: '/stock/announcements' },
        { title: announcement.code, href: `/stock/announcements/${announcement.id}` },
    ];

    const submitAction = (routeName: string, payload: Record<string, unknown>) => {
        router.post(route(routeName, announcement.id), payload as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setDialog(null);
                setNote('');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Pengumuman ${announcement.code}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`${announcement.code} · ${announcement.title}`}
                    description={`Periode ${formatDateTime(announcement.starts_at)} – ${formatDateTime(announcement.ends_at)} · ${announcement.location}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('stock.announcements.index')}>
                                    <ArrowLeft /> Daftar Pengumuman
                                </Link>
                            </Button>
                            {can.edit && (
                                <Button variant="outline" asChild>
                                    <Link href={route('stock.announcements.edit', announcement.id)}>
                                        <Edit3 /> Ubah Draf
                                    </Link>
                                </Button>
                            )}
                            {can.submit && (
                                <Button onClick={() => submitAction('stock.announcements.submit', {})} disabled={processing}>
                                    <Send /> Ajukan Persetujuan
                                </Button>
                            )}
                            {can.approve && (
                                <Button onClick={() => setDialog('approve')}>
                                    <CheckCircle2 /> Setujui Tayang
                                </Button>
                            )}
                            {can.reject && (
                                <Button variant="outline" onClick={() => setDialog('reject')}>
                                    <XCircle /> Tolak
                                </Button>
                            )}
                            {can.create_publication && (
                                <Button variant="outline" asChild>
                                    <Link href={`${route('publications.create')}?template=pmi_urgent_need&announcement_id=${announcement.id}`}>
                                        <Sparkles /> Buat Poster di Studio Publikasi
                                    </Link>
                                </Button>
                            )}
                            {can.archive && (
                                <Button variant="outline" onClick={() => setDialog('archive')}>
                                    <Archive /> Hentikan / Arsipkan
                                </Button>
                            )}
                        </div>
                    }
                />

                {announcement.status === 'needs_review' && (
                    <Alert>
                        <AlertTriangle className="size-4" />
                        <AlertTitle>Perlu Tinjau — Kebutuhan Stok Sudah Terpenuhi</AlertTitle>
                        <AlertDescription className="grid gap-3">
                            <span>
                                Seluruh golongan darah target pada pengumuman ini telah memenuhi ambang batas / target rilis sejak{' '}
                                {formatDateTime(announcement.fulfilled_at)}. Tinjau apakah pengumuman dapat dihentikan atau tetap ditayangkan.
                            </span>
                            {can.review && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        onClick={() => submitAction('stock.announcements.review', { decision: 'archive' })}
                                        disabled={processing}
                                    >
                                        <Archive /> Nonaktifkan &amp; Arsipkan
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => submitAction('stock.announcements.review', { decision: 'keep' })}
                                        disabled={processing}
                                    >
                                        Pertahankan Tayang
                                    </Button>
                                </div>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                {announcement.status === 'rejected' && announcement.rejection_reason && (
                    <Alert variant="destructive">
                        <XCircle className="size-4" />
                        <AlertTitle>Pengumuman Ditolak</AlertTitle>
                        <AlertDescription>{announcement.rejection_reason}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="grid content-start gap-4 rounded-xl border p-5 lg:col-span-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">Isi Pengumuman Publik</h2>
                            <StatusBadge label={announcement.status_label} tone={statusTone[announcement.status] ?? 'neutral'} />
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {announcement.blood_groups.map((bg) => (
                                <Badge key={bg} variant="secondary">
                                    Golongan {bg}
                                </Badge>
                            ))}
                            {announcement.components.map((comp) => (
                                <Badge key={comp.id} variant="outline">
                                    {comp.code} — {comp.name}
                                </Badge>
                            ))}
                        </div>

                        <div className="grid gap-3 rounded-lg bg-slate-50 p-4 text-sm dark:bg-neutral-900">
                            <p className="leading-relaxed whitespace-pre-line">{announcement.message}</p>
                            <p className="text-muted-foreground border-t pt-3 leading-relaxed whitespace-pre-line">{announcement.voluntary_call}</p>
                        </div>

                        <dl className="grid grid-cols-2 gap-3">
                            <Info label="Lokasi Pelayanan">{announcement.location}</Info>
                            <Info label="Periode Tayang">
                                {formatDateTime(announcement.starts_at)} s.d. {formatDateTime(announcement.ends_at)}
                            </Info>
                            <Info label="Kontak Resmi">
                                {announcement.official_contact_label ?? '—'}
                                {announcement.official_contact_phone ? ` · Telp: ${announcement.official_contact_phone}` : ''}
                                {announcement.official_contact_whatsapp ? ` · WA: ${announcement.official_contact_whatsapp}` : ''}
                            </Info>
                            <Info label="Saat Kebutuhan Terpenuhi">
                                {announcement.auto_deactivate_when_fulfilled ? 'Nonaktifkan otomatis' : 'Tandai Perlu Tinjau petugas'}
                            </Info>
                        </dl>

                        {announcement.schedules.length > 0 && (
                            <div className="grid gap-2 border-t pt-3">
                                <h3 className="text-sm font-medium">Jadwal Donor Terkait</h3>
                                <ul className="grid gap-1 text-xs">
                                    {announcement.schedules.map((sch) => (
                                        <li key={sch.id} className="text-muted-foreground">
                                            • {sch.title} · {formatDateTime(sch.starts_at)} {sch.location ? `(${sch.location})` : ''}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </section>

                    <section className="grid content-start gap-4 rounded-xl border p-5">
                        <h2 className="font-semibold">Status Pemenuhan &amp; Approval</h2>
                        <div className="grid gap-2">
                            {fulfillment.targets.map((row) => (
                                <div key={row.blood_group} className="flex items-center justify-between rounded-md border p-2.5 text-sm">
                                    <div>
                                        <span className="font-semibold">{row.blood_group}</span>
                                        <div className="text-muted-foreground text-xs">
                                            Rilis: {formatNumber(row.available)} / target {formatNumber(row.target)} kantong
                                        </div>
                                    </div>
                                    <Badge variant={row.met ? 'default' : 'outline'}>{row.met ? 'Terpenuhi' : 'Masih butuh'}</Badge>
                                </div>
                            ))}
                        </div>

                        <dl className="grid gap-2 border-t pt-3">
                            <Info label="Disusun Oleh">{announcement.creator}</Info>
                            <Info label="Diajukan Oleh">
                                {announcement.submitter ?? '—'}
                                {announcement.submitted_at ? ` (${formatDateTime(announcement.submitted_at)})` : ''}
                            </Info>
                            <Info label="Disetujui Oleh">
                                {announcement.approver ?? '—'}
                                {announcement.approved_at ? ` (${formatDateTime(announcement.approved_at)})` : ''}
                            </Info>
                            {announcement.archiver && (
                                <Info label="Diarsipkan Oleh">
                                    {announcement.archiver} ({formatDateTime(announcement.archived_at)}) — {announcement.archive_reason}
                                </Info>
                            )}
                        </dl>
                    </section>
                </div>

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Riwayat Perubahan &amp; Evaluasi</h2>
                    <ul className="grid gap-2 text-sm">
                        {events.map((event) => (
                            <li key={event.id} className="flex flex-wrap items-baseline justify-between gap-2 border-b pb-2 last:border-0">
                                <div>
                                    <span className="font-medium">{eventLabels[event.action] ?? event.action}</span>
                                    {event.note && <span className="text-muted-foreground"> — {event.note}</span>}
                                </div>
                                <span className="text-muted-foreground text-xs">
                                    {event.user} · {formatDateTime(event.created_at)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            {dialog !== null && (
                <Dialog open onOpenChange={(open) => !open && setDialog(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {dialog === 'approve'
                                    ? 'Setujui Pengumuman Kebutuhan Stok'
                                    : dialog === 'reject'
                                      ? 'Tolak Pengumuman'
                                      : 'Hentikan / Arsipkan Pengumuman'}
                            </DialogTitle>
                            <DialogDescription>{announcement.title}</DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="sa-note">{dialog === 'approve' ? 'Catatan persetujuan (opsional)' : 'Alasan *'}</Label>
                            <Textarea id="sa-note" rows={3} value={note} onChange={(e) => setNote(e.target.value)} required={dialog !== 'approve'} />
                            <InputError message={undefined} />
                        </div>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setDialog(null)}>
                                Batal
                            </Button>
                            <Button
                                disabled={processing || (dialog !== 'approve' && note.trim() === '')}
                                onClick={() => {
                                    if (dialog === 'approve') {
                                        submitAction('stock.announcements.approve', { note });
                                    } else if (dialog === 'reject') {
                                        submitAction('stock.announcements.reject', { reason: note });
                                    } else {
                                        submitAction('stock.announcements.archive', { reason: note });
                                    }
                                }}
                            >
                                {processing && <LoaderCircle className="animate-spin" />}
                                Konfirmasi
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
