import RequestScopeBar, { approvalTone } from '@/components/attendance/request-scope-bar';
import ReviewDialog from '@/components/attendance/review-dialog';
import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, useForm } from '@inertiajs/react';
import { Check, LoaderCircle, Plus, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface CorrectionRow extends Record<string, unknown> {
    id: number;
    employee: { id: number; name: string; employee_number: string } | null;
    is_mine: boolean;
    can_review: boolean;
    work_date: string;
    requested_check_in: string | null;
    requested_check_out: string | null;
    original_check_in_at: string | null;
    original_check_out_at: string | null;
    reason: string;
    status: string;
    status_label: string;
    reviewer: string | null;
    review_note: string | null;
}

interface Props {
    records: Paginated<CorrectionRow>;
    scope: 'mine' | 'all';
    query: TableQuery;
    can: { submit: boolean; viewAll: boolean; approve: boolean; reject: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Koreksi Absensi', href: '/attendance/corrections' }];

export default function Corrections({ records, scope, query, can }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [review, setReview] = useState<{ url: string; decision: 'approve' | 'reject'; title: string } | null>(null);

    const columns: DataTableColumn<CorrectionRow>[] = [
        ...(scope === 'all' ? [{ key: 'employee', header: 'Pegawai', cell: (row: CorrectionRow) => row.employee?.name ?? '-' }] : []),
        { key: 'work_date', header: 'Tanggal', sortable: true, cell: (row) => formatDate(row.work_date) },
        {
            key: 'requested',
            header: 'Diajukan',
            cell: (row) => `${row.requested_check_in ?? '—'} → ${row.requested_check_out ?? '—'}`,
        },
        {
            key: 'original',
            header: 'Data asli',
            cell: (row) =>
                row.status === 'approved' ? (
                    `${formatTime(row.original_check_in_at)} → ${formatTime(row.original_check_out_at)}`
                ) : (
                    <span className="text-muted-foreground">-</span>
                ),
        },
        { key: 'reason', header: 'Alasan' },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <StatusBadge label={row.status_label} tone={approvalTone(row.status)} />
                    {row.reviewer && <span className="text-muted-foreground text-xs">oleh {row.reviewer}</span>}
                    {row.review_note && <span className="text-muted-foreground text-xs">“{row.review_note}”</span>}
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) =>
                row.status === 'pending' &&
                row.can_review && (
                    <div className="flex justify-end gap-1">
                        {can.approve && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setReview({
                                        url: route('attendance.corrections.approve', row.id),
                                        decision: 'approve',
                                        title: `${row.employee?.name} — ${formatDate(row.work_date)}`,
                                    })
                                }
                            >
                                <Check /> Setujui
                            </Button>
                        )}
                        {can.reject && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    setReview({
                                        url: route('attendance.corrections.reject', row.id),
                                        decision: 'reject',
                                        title: `${row.employee?.name} — ${formatDate(row.work_date)}`,
                                    })
                                }
                            >
                                <X /> Tolak
                            </Button>
                        )}
                    </div>
                ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Koreksi Absensi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Koreksi Absensi"
                    description="Ajukan perbaikan bila lupa absen atau terkendala GPS/kamera. Data baru berubah setelah disetujui."
                    actions={
                        can.submit && (
                            <Button onClick={() => setFormOpen(true)}>
                                <Plus /> Ajukan Koreksi
                            </Button>
                        )
                    }
                />
                <RequestScopeBar routeName="attendance.corrections.index" scope={scope} query={query} canViewAll={can.viewAll} />
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada pengajuan koreksi" />
            </div>

            <CorrectionForm open={formOpen} onClose={() => setFormOpen(false)} />
            <ReviewDialog target={review} onClose={() => setReview(null)} />
        </AppLayout>
    );
}

function CorrectionForm({ open, onClose }: { open: boolean; onClose: () => void }) {
    const today = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        work_date: today,
        requested_check_in: '',
        requested_check_out: '',
        reason: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            ...values,
            requested_check_in: values.requested_check_in || null,
            requested_check_out: values.requested_check_out || null,
        }));
        post(route('attendance.corrections.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Ajukan Koreksi Absensi</DialogTitle>
                        <DialogDescription>Maksimal 31 hari ke belakang. Isi jam yang benar sesuai kehadiran Anda.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="correction-date">Tanggal</Label>
                        <Input
                            id="correction-date"
                            type="date"
                            max={today}
                            value={data.work_date}
                            onChange={(e) => setData('work_date', e.target.value)}
                        />
                        <InputError message={errors.work_date} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="correction-in">Jam masuk</Label>
                            <Input
                                id="correction-in"
                                type="time"
                                value={data.requested_check_in}
                                onChange={(e) => setData('requested_check_in', e.target.value)}
                            />
                            <InputError message={errors.requested_check_in} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="correction-out">Jam pulang</Label>
                            <Input
                                id="correction-out"
                                type="time"
                                value={data.requested_check_out}
                                onChange={(e) => setData('requested_check_out', e.target.value)}
                            />
                            <InputError message={errors.requested_check_out} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="correction-reason">Alasan</Label>
                        <Textarea id="correction-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={3} required />
                        <InputError message={errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Kirim Koreksi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
