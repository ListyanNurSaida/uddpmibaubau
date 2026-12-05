import ConfirmDialog from '@/components/shared/confirm-dialog';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Edit, Send, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Props {
    target: {
        id: number;
        period_name: string;
        metric_label: string;
        group_label: string;
        formula: string;
        is_manual: boolean;
        title: string;
        scope_label: string;
        unit: string;
        comparison_mode: string;
        target_value: number;
        actual_value: number;
        variance: number;
        achievement_pct: number;
        achieved: boolean;
        version: number;
        status: string;
        status_label: string;
    };
    detail: {
        definition_note: string | null;
        approval_note: string | null;
        approved_at: string | null;
        approver_name: string | null;
        creator_name: string | null;
        manual_actual_value: number | null;
        period_starts_on: string;
        period_ends_on: string;
    };
    revisions: Array<{
        id: number;
        version: number;
        previous_value: number | null;
        new_value: number;
        change_reason: string;
        approval_note: string | null;
        status: string;
        requester_name: string;
        approver_name: string | null;
        approved_at: string | null;
        created_at: string;
    }>;
    activities: Array<{
        id: number;
        code: string;
        title: string;
        category: string;
        starts_at: string;
        status: string;
        status_label: string;
        actual_participants: number | null;
        actual_bags: number | null;
    }>;
    can: { update: boolean; approve: boolean; reject: boolean };
}

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    pending_approval: 'warning',
    approved: 'success',
    rejected: 'danger',
    pending: 'warning',
};

export default function TargetShow({ target, detail, revisions, activities, can }: Props) {
    const [rejectOpen, setRejectOpen] = useState(false);
    const [rejectRevId, setRejectRevId] = useState<number | null>(null);

    const revisionForm = useForm({
        new_value: String(target.target_value),
        change_reason: '',
    });

    const manualForm = useForm({
        manual_actual_value: detail.manual_actual_value !== null ? String(detail.manual_actual_value) : '0',
    });

    const hasPendingRevision = revisions.some((r) => r.status === 'pending');

    const submitRevision = (e: FormEvent) => {
        e.preventDefault();
        revisionForm.post(route('targets.revisions.store', target.id), {
            onSuccess: () => revisionForm.reset('change_reason'),
        });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Target & Pencapaian', href: '/targets' },
        { title: target.title, href: route('targets.show', target.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={target.title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={target.title}
                    description={`${target.period_name} (${formatDate(detail.period_starts_on)} – ${formatDate(detail.period_ends_on)}) · Versi ${target.version}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('targets.index')}>
                                    <ArrowLeft /> Kembali
                                </Link>
                            </Button>
                            {can.update && (target.status === 'draft' || target.status === 'rejected') && (
                                <>
                                    <Button variant="outline" asChild>
                                        <Link href={route('targets.edit', target.id)}>
                                            <Edit /> Ubah
                                        </Link>
                                    </Button>
                                    <Button onClick={() => router.post(route('targets.submit', target.id))}>
                                        <Send /> Ajukan Persetujuan
                                    </Button>
                                </>
                            )}
                            {can.approve && target.status === 'pending_approval' && (
                                <Button onClick={() => router.post(route('targets.approve', target.id))}>
                                    <Check /> Setujui Target
                                </Button>
                            )}
                            {can.reject && target.status === 'pending_approval' && (
                                <Button variant="destructive" onClick={() => setRejectOpen(true)}>
                                    <X /> Tolak
                                </Button>
                            )}
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Target</span>
                        <span className="text-2xl font-semibold tabular-nums">
                            {formatNumber(target.target_value, 1)} {target.unit}
                        </span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Realisasi</span>
                        <span className="text-2xl font-semibold tabular-nums">
                            {formatNumber(target.actual_value, 1)} {target.unit}
                        </span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Capaian</span>
                        <span className="text-2xl font-semibold tabular-nums">{formatNumber(target.achievement_pct, 1)}%</span>
                    </div>
                    <div className="grid gap-1 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Status Persetujuan</span>
                        <div className="pt-1">
                            <StatusBadge label={target.status_label} tone={statusTone[target.status] ?? 'neutral'} />
                        </div>
                    </div>
                </div>

                <section className="grid gap-2 rounded-xl border p-4 text-sm">
                    <div>
                        <span className="font-semibold">Indikator:</span> {target.metric_label} ({target.group_label})
                    </div>
                    {target.scope_label && (
                        <div>
                            <span className="font-semibold">Cakupan:</span> {target.scope_label}
                        </div>
                    )}
                    <div>
                        <span className="font-semibold">Rumus Perhitungan:</span> {target.formula}
                    </div>
                    {detail.definition_note && (
                        <div>
                            <span className="font-semibold">Catatan Definisi:</span> {detail.definition_note}
                        </div>
                    )}
                    {detail.approval_note && (
                        <div>
                            <span className="font-semibold">Catatan Persetujuan:</span> {detail.approval_note}
                            {detail.approver_name && ` — ${detail.approver_name} (${formatDateTime(detail.approved_at)})`}
                        </div>
                    )}
                </section>

                {target.is_manual && can.update && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            manualForm.post(route('targets.manual-actual', target.id));
                        }}
                        className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="manual_actual_value">Input Capaian Indikator Mutu ({target.unit})</Label>
                            <Input
                                id="manual_actual_value"
                                type="number"
                                step="0.01"
                                value={manualForm.data.manual_actual_value}
                                onChange={(e) => manualForm.setData('manual_actual_value', e.target.value)}
                                className="w-48"
                            />
                        </div>
                        <Button type="submit" disabled={manualForm.processing}>
                            Simpan Capaian
                        </Button>
                    </form>
                )}

                {target.status === 'approved' && can.update && !hasPendingRevision && (
                    <form onSubmit={submitRevision} className="grid gap-3 rounded-xl border p-4">
                        <h2 className="text-sm font-semibold">Usulkan Revisi Nilai Target (Versi {target.version + 1})</h2>
                        <div className="grid gap-3 md:grid-cols-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="new_value">Nilai Target Baru ({target.unit})</Label>
                                <Input
                                    id="new_value"
                                    type="number"
                                    step="0.01"
                                    value={revisionForm.data.new_value}
                                    onChange={(e) => revisionForm.setData('new_value', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="grid gap-1.5 md:col-span-2">
                                <Label htmlFor="change_reason">Alasan Perubahan</Label>
                                <Input
                                    id="change_reason"
                                    value={revisionForm.data.change_reason}
                                    onChange={(e) => revisionForm.setData('change_reason', e.target.value)}
                                    placeholder="Jelaskan dasar penyesuaian target…"
                                    required
                                />
                            </div>
                        </div>
                        <div className="flex justify-end">
                            <Button type="submit" disabled={revisionForm.processing}>
                                Ajukan Revisi
                            </Button>
                        </div>
                    </form>
                )}

                <section className="grid gap-3 rounded-xl border p-4">
                    <h2 className="text-sm font-semibold">Riwayat Versi &amp; Persetujuan Target</h2>
                    {revisions.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada revisi target.</p>
                    ) : (
                        <div className="divide-y">
                            {revisions.map((rev) => (
                                <div key={rev.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                    <div className="grid gap-0.5">
                                        <div className="flex items-center gap-2 font-medium">
                                            <span>
                                                Versi {rev.version}: {formatNumber(rev.previous_value, 1)} → {formatNumber(rev.new_value, 1)}{' '}
                                                {target.unit}
                                            </span>
                                            <StatusBadge label={rev.status} tone={statusTone[rev.status] ?? 'neutral'} />
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            Alasan: {rev.change_reason} · Diajukan {rev.requester_name} ({formatDateTime(rev.created_at)})
                                        </p>
                                        {rev.approval_note && <p className="text-xs">Catatan pimpinan: {rev.approval_note}</p>}
                                    </div>
                                    {rev.status === 'pending' && (
                                        <div className="flex gap-2">
                                            {can.approve && (
                                                <Button size="sm" onClick={() => router.post(route('targets.revisions.approve', rev.id))}>
                                                    Setujui
                                                </Button>
                                            )}
                                            {can.reject && (
                                                <Button size="sm" variant="destructive" onClick={() => setRejectRevId(rev.id)}>
                                                    Tolak
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-4">
                    <h2 className="text-sm font-semibold">Kegiatan Terkait Target Ini</h2>
                    {activities.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada kegiatan yang ditautkan ke target ini.</p>
                    ) : (
                        <div className="divide-y">
                            {activities.map((a) => (
                                <div key={a.id} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                                    <div>
                                        <Link href={route('activities.show', a.id)} className="text-primary font-medium hover:underline">
                                            {a.code} — {a.title}
                                        </Link>
                                        <p className="text-muted-foreground text-xs">
                                            {a.category} · {formatDateTime(a.starts_at)}
                                        </p>
                                    </div>
                                    <StatusBadge label={a.status_label} />
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            <ConfirmDialog
                open={rejectOpen}
                onOpenChange={setRejectOpen}
                title="Tolak Target"
                description="Masukkan alasan penolakan agar penyusun dapat memperbaiki target."
                confirmLabel="Tolak Target"
                destructive
                requireReason
                onConfirm={(reason) => {
                    router.post(route('targets.reject', target.id), { reason }, { onSuccess: () => setRejectOpen(false) });
                }}
            />

            <ConfirmDialog
                open={rejectRevId !== null}
                onOpenChange={(open) => !open && setRejectRevId(null)}
                title="Tolak Usulan Revisi Target"
                confirmLabel="Tolak Revisi"
                destructive
                requireReason
                onConfirm={(reason) => {
                    if (rejectRevId !== null) {
                        router.post(route('targets.revisions.reject', rejectRevId), { reason }, { onSuccess: () => setRejectRevId(null) });
                    }
                }}
            />
        </AppLayout>
    );
}
