import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import FileUploader from '@/components/shared/file-uploader';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Archive, ArrowDown, ArrowLeft, ArrowUp, Check, Edit, ExternalLink, RotateCcw, Send, Star, Trash2, Upload } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface MediaItem {
    id: number;
    original_name: string;
    caption: string;
    description: string;
    sort_order: number;
    is_cover: boolean;
    publication_approved: boolean;
    consent_note: string;
    consent_by_name: string | null;
    consent_at: string | null;
    preview_url: string;
}

interface Props {
    activity: {
        id: number;
        code: string;
        title: string;
        category: string;
        activity_type_label: string;
        is_donor_schedule: boolean;
        show_on_landing: boolean;
        starts_at: string;
        ends_at: string;
        location_name: string;
        address: string | null;
        responsible: string;
        target_period: { id: number; name: string } | null;
        target: { id: number; title: string } | null;
        target_participants: number | null;
        actual_participants: number | null;
        target_bags: number | null;
        actual_bags: number | null;
        plan_summary: string | null;
        description: string | null;
        result_summary: string | null;
        evaluation_notes: string | null;
        status: string;
        status_label: string;
        published_at: string | null;
        archived_at: string | null;
        public_url: string | null;
    };
    media: MediaItem[];
    approvals: Array<{
        id: number;
        action: string;
        from_status: string | null;
        to_status: string;
        note: string | null;
        actor_name: string;
        acted_at: string;
    }>;
    can: { update: boolean; approve: boolean; reject: boolean };
}

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    in_review: 'warning',
    published: 'success',
    archived: 'info',
};

function MediaCard({
    item,
    index,
    total,
    canUpdate,
    onMove,
}: {
    item: MediaItem;
    index: number;
    total: number;
    canUpdate: boolean;
    onMove: (index: number, delta: -1 | 1) => void;
}) {
    const { data, setData, put, processing, errors } = useForm({
        caption: item.caption,
        description: item.description,
        publication_approved: item.publication_approved as boolean,
        consent_note: item.consent_note,
    });

    const saveMeta = () => {
        put(route('activities.media.update', item.id), { preserveScroll: true });
    };

    return (
        <div className="grid gap-3 rounded-xl border p-3">
            <div className="bg-muted relative aspect-[16/10] overflow-hidden rounded-lg">
                <img src={item.preview_url} alt={item.caption || item.original_name} className="size-full object-cover" />
                <div className="absolute top-2 left-2 flex gap-1.5">
                    {item.is_cover && <StatusBadge label="Foto Sampul" tone="info" />}
                    <StatusBadge
                        label={item.publication_approved ? 'Disetujui Publik' : 'Privat Internal'}
                        tone={item.publication_approved ? 'success' : 'warning'}
                    />
                </div>
            </div>

            <div className="grid gap-2 text-xs">
                <Input value={data.caption} onChange={(e) => setData('caption', e.target.value)} placeholder="Caption foto…" disabled={!canUpdate} />
                <InputError message={errors.caption} />
                <Input
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    placeholder="Keterangan singkat…"
                    disabled={!canUpdate}
                />
                <InputError message={errors.description} />

                <label className="flex items-start gap-2 pt-1">
                    <Checkbox
                        checked={data.publication_approved}
                        onCheckedChange={(checked) => setData('publication_approved', checked === true)}
                        disabled={!canUpdate}
                    />
                    <span>Persetujuan publikasi foto (aman untuk publik / izin subjek telah diperoleh)</span>
                </label>

                {data.publication_approved && (
                    <div className="grid gap-1">
                        <Input
                            value={data.consent_note}
                            onChange={(e) => setData('consent_note', e.target.value)}
                            placeholder="Dasar persetujuan * (wajib diisi, mis. Izin peserta)"
                            disabled={!canUpdate}
                        />
                        <InputError message={errors.consent_note} />
                    </div>
                )}

                {item.consent_by_name && (
                    <span className="text-muted-foreground">
                        Disetujui oleh {item.consent_by_name} ({formatDateTime(item.consent_at)})
                    </span>
                )}
            </div>

            {canUpdate && (
                <div className="flex flex-wrap items-center justify-between gap-1.5 border-t pt-2">
                    <div className="flex gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            disabled={index === 0}
                            onClick={() => onMove(index, -1)}
                            aria-label="Geser naik"
                        >
                            <ArrowUp className="size-3.5" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            disabled={index === total - 1}
                            onClick={() => onMove(index, 1)}
                            aria-label="Geser turun"
                        >
                            <ArrowDown className="size-3.5" />
                        </Button>
                        {!item.is_cover && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => router.put(route('activities.media.update', item.id), { is_cover: true }, { preserveScroll: true })}
                            >
                                <Star className="size-3.5" /> Jadikan Sampul
                            </Button>
                        )}
                    </div>
                    <div className="flex gap-1.5">
                        <Button type="button" size="sm" variant="outline" onClick={saveMeta} disabled={processing}>
                            Simpan
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() => router.delete(route('activities.media.destroy', item.id), { preserveScroll: true })}
                            aria-label="Hapus foto"
                        >
                            <Trash2 className="size-3.5" />
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

export default function ActivityShow({ activity, media, approvals, can }: Props) {
    const [returnOpen, setReturnOpen] = useState(false);

    const uploadForm = useForm<{
        files: File[];
        caption: string;
        description: string;
        publication_approved: boolean;
        consent_note: string;
    }>({
        files: [],
        caption: '',
        description: '',
        publication_approved: false,
        consent_note: '',
    });

    const uploadSubmit = (e: FormEvent) => {
        e.preventDefault();
        uploadForm.post(route('activities.media.store', activity.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset(),
        });
    };

    const moveMedia = (index: number, delta: -1 | 1) => {
        const ids = media.map((m) => m.id);
        const targetIndex = index + delta;
        if (targetIndex < 0 || targetIndex >= ids.length) {
            return;
        }
        [ids[index], ids[targetIndex]] = [ids[targetIndex], ids[index]];
        router.post(route('activities.media.reorder', activity.id), { ordered_ids: ids }, { preserveScroll: true });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Kegiatan & Dokumentasi', href: '/activities' },
        { title: activity.code, href: route('activities.show', activity.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${activity.code} — ${activity.title}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`${activity.code} — ${activity.title}`}
                    description={`${activity.category} · ${activity.activity_type_label} · ${formatDateTime(activity.starts_at)} – ${formatDateTime(activity.ends_at)}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('activities.index')}>
                                    <ArrowLeft /> Kembali
                                </Link>
                            </Button>
                            {activity.public_url && (
                                <Button variant="outline" asChild>
                                    <a href={activity.public_url} target="_blank" rel="noopener">
                                        <ExternalLink /> Lihat Halaman Publik
                                    </a>
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={route('activities.edit', activity.id)}>
                                        <Edit /> Ubah
                                    </Link>
                                </Button>
                            )}
                            {can.update && activity.status === 'draft' && (
                                <Button onClick={() => router.post(route('activities.submit', activity.id))}>
                                    <Send /> Ajukan Review
                                </Button>
                            )}
                            {can.approve && activity.status === 'in_review' && (
                                <Button onClick={() => router.post(route('activities.publish', activity.id))}>
                                    <Check /> Setujui &amp; Terbitkan
                                </Button>
                            )}
                            {can.reject && (activity.status === 'in_review' || activity.status === 'published') && (
                                <Button variant="outline" onClick={() => setReturnOpen(true)}>
                                    <RotateCcw /> Kembalikan ke Draf
                                </Button>
                            )}
                            {can.approve && activity.status === 'published' && (
                                <Button variant="secondary" onClick={() => router.post(route('activities.archive', activity.id))}>
                                    <Archive /> Arsipkan
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Status Publikasi</span>
                        <div className="pt-1">
                            <StatusBadge label={activity.status_label} tone={statusTone[activity.status] ?? 'neutral'} />
                        </div>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Peserta (Realisasi / Target)</span>
                        <span className="text-xl font-semibold tabular-nums">
                            {formatNumber(activity.actual_participants ?? 0)} / {formatNumber(activity.target_participants ?? 0)}
                        </span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Kantong (Realisasi / Target)</span>
                        <span className="text-xl font-semibold tabular-nums">
                            {formatNumber(activity.actual_bags ?? 0)} / {formatNumber(activity.target_bags ?? 0)}
                        </span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Penanggung Jawab</span>
                        <span className="text-sm font-semibold">{activity.responsible}</span>
                    </div>
                </div>

                <section className="grid gap-2 rounded-xl border p-4 text-sm">
                    <div>
                        <span className="font-semibold">Lokasi:</span> {activity.location_name}
                        {activity.address ? ` — ${activity.address}` : ''}
                    </div>
                    {activity.target_period && (
                        <div>
                            <span className="font-semibold">Periode Target:</span> {activity.target_period.name}
                            {activity.target ? ` (${activity.target.title})` : ''}
                        </div>
                    )}
                    <div>
                        <span className="font-semibold">Penayangan Publik:</span>{' '}
                        {activity.show_on_landing ? 'Tampil di Landing Page' : 'Internal saja'}
                        {activity.is_donor_schedule ? ' · Masuk Jadwal Donor Publik' : ''}
                    </div>
                    {activity.plan_summary && (
                        <div>
                            <span className="font-semibold">Rencana:</span> {activity.plan_summary}
                        </div>
                    )}
                    {activity.description && (
                        <div>
                            <span className="font-semibold">Deskripsi:</span> {activity.description}
                        </div>
                    )}
                    {activity.result_summary && (
                        <div>
                            <span className="font-semibold">Hasil:</span> {activity.result_summary}
                        </div>
                    )}
                    {activity.evaluation_notes && (
                        <div>
                            <span className="font-semibold">Evaluasi:</span> {activity.evaluation_notes}
                        </div>
                    )}
                </section>

                <section className="grid gap-4 rounded-xl border p-4">
                    <h2 className="text-sm font-semibold">Galeri Foto &amp; Persetujuan Publikasi ({media.length})</h2>

                    {can.update && (
                        <form onSubmit={uploadSubmit} className="bg-muted/30 grid gap-3 rounded-xl border p-4">
                            <FileUploader
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                maxSizeMb={4}
                                value={uploadForm.data.files}
                                onChange={(files) => uploadForm.setData('files', files)}
                                error={uploadForm.errors.files}
                            />
                            <div className="grid gap-3 md:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="media-caption">Caption bawaan (opsional)</Label>
                                    <Input
                                        id="media-caption"
                                        value={uploadForm.data.caption}
                                        onChange={(e) => uploadForm.setData('caption', e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="media-desc">Keterangan (opsional)</Label>
                                    <Input
                                        id="media-desc"
                                        value={uploadForm.data.description}
                                        onChange={(e) => uploadForm.setData('description', e.target.value)}
                                    />
                                </div>
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={uploadForm.data.publication_approved}
                                    onCheckedChange={(checked) => uploadForm.setData('publication_approved', checked === true)}
                                />
                                Foto memiliki persetujuan publikasi (aman jika menampilkan wajah/peserta)
                            </label>
                            {uploadForm.data.publication_approved && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="consent-note">Catatan Persetujuan Publikasi</Label>
                                    <Input
                                        id="consent-note"
                                        value={uploadForm.data.consent_note}
                                        onChange={(e) => uploadForm.setData('consent_note', e.target.value)}
                                        placeholder="Contoh: Persetujuan tertulis peserta / foto dokumentasi resmi"
                                        required
                                    />
                                    {uploadForm.errors.consent_note && <p className="text-destructive text-xs">{uploadForm.errors.consent_note}</p>}
                                </div>
                            )}
                            <div className="flex justify-end">
                                <Button type="submit" disabled={uploadForm.processing || uploadForm.data.files.length === 0}>
                                    <Upload /> Unggah Foto
                                </Button>
                            </div>
                        </form>
                    )}

                    {media.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada foto kegiatan yang diunggah.</p>
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            {media.map((item, idx) => (
                                <MediaCard key={item.id} item={item} index={idx} total={media.length} canUpdate={can.update} onMove={moveMedia} />
                            ))}
                        </div>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-4">
                    <h2 className="text-sm font-semibold">Riwayat Review &amp; Publikasi</h2>
                    <div className="divide-y text-sm">
                        {approvals.map((ap) => (
                            <div key={ap.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <div>
                                    <span className="font-medium">{ap.action}</span>{' '}
                                    <span className="text-muted-foreground text-xs">
                                        ({ap.from_status ?? 'baru'} → {ap.to_status}) oleh {ap.actor_name}
                                    </span>
                                    {ap.note && <p className="text-muted-foreground text-xs">Catatan: {ap.note}</p>}
                                </div>
                                <span className="text-muted-foreground text-xs">{formatDateTime(ap.acted_at)}</span>
                            </div>
                        ))}
                    </div>
                </section>
            </div>

            <ConfirmDialog
                open={returnOpen}
                onOpenChange={setReturnOpen}
                title="Kembalikan Kegiatan ke Draf"
                description="Kegiatan akan ditarik dari tampilan publik dan dikembalikan ke draf untuk revisi."
                confirmLabel="Kembalikan"
                destructive
                requireReason
                onConfirm={(reason) => {
                    router.post(route('activities.return', activity.id), { reason }, { onSuccess: () => setReturnOpen(false) });
                }}
            />
        </AppLayout>
    );
}
