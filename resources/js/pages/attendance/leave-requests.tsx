import RequestScopeBar, { approvalTone } from '@/components/attendance/request-scope-bar';
import ReviewDialog from '@/components/attendance/review-dialog';
import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, LoaderCircle, Paperclip, Plus, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface LeaveRow extends Record<string, unknown> {
    id: number;
    employee: { id: number; name: string; employee_number: string } | null;
    is_mine: boolean;
    can_review: boolean;
    type: string;
    type_label: string;
    start_date: string;
    end_date: string;
    days: number;
    reason: string;
    has_attachment: boolean;
    status: string;
    status_label: string;
    reviewer: string | null;
    review_note: string | null;
}

interface Props {
    records: Paginated<LeaveRow>;
    scope: 'mine' | 'all';
    query: TableQuery;
    types: Array<{ value: string; label: string }>;
    can: { submit: boolean; viewAll: boolean; approve: boolean; reject: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Izin, Sakit, Cuti & Dinas', href: '/attendance/leave-requests' }];

export default function LeaveRequests({ records, scope, query, types, can }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [review, setReview] = useState<{ url: string; decision: 'approve' | 'reject'; title: string } | null>(null);
    const [cancelling, setCancelling] = useState<LeaveRow | null>(null);

    const columns: DataTableColumn<LeaveRow>[] = [
        ...(scope === 'all' ? [{ key: 'employee', header: 'Pegawai', cell: (row: LeaveRow) => row.employee?.name ?? '-' }] : []),
        { key: 'type_label', header: 'Jenis' },
        {
            key: 'start_date',
            header: 'Tanggal',
            sortable: true,
            cell: (row) => (
                <span className="whitespace-nowrap">
                    {formatDate(row.start_date)}
                    {row.end_date !== row.start_date && ` – ${formatDate(row.end_date)}`}{' '}
                    <span className="text-muted-foreground">({row.days} hari)</span>
                </span>
            ),
        },
        {
            key: 'reason',
            header: 'Alasan',
            cell: (row) => (
                <div className="grid gap-1">
                    <span>{row.reason}</span>
                    {row.has_attachment && (
                        <a
                            href={route('attendance.leave-requests.attachment', row.id)}
                            target="_blank"
                            rel="noopener"
                            className="text-primary inline-flex items-center gap-1 text-xs hover:underline"
                        >
                            <Paperclip className="size-3" /> Lampiran
                        </a>
                    )}
                </div>
            ),
        },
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
                row.status === 'pending' && (
                    <div className="flex justify-end gap-1">
                        {row.can_review && can.approve && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setReview({
                                        url: route('attendance.leave-requests.approve', row.id),
                                        decision: 'approve',
                                        title: `${row.type_label} — ${row.employee?.name}`,
                                    })
                                }
                            >
                                <Check /> Setujui
                            </Button>
                        )}
                        {row.can_review && can.reject && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    setReview({
                                        url: route('attendance.leave-requests.reject', row.id),
                                        decision: 'reject',
                                        title: `${row.type_label} — ${row.employee?.name}`,
                                    })
                                }
                            >
                                <X /> Tolak
                            </Button>
                        )}
                        {row.is_mine && (
                            <Button size="sm" variant="ghost" onClick={() => setCancelling(row)}>
                                Batalkan
                            </Button>
                        )}
                    </div>
                ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Izin, Sakit, Cuti & Dinas" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Izin, Sakit, Cuti & Dinas Luar"
                    description="Ajukan ketidakhadiran dan pantau status persetujuannya."
                    actions={
                        can.submit && (
                            <Button onClick={() => setFormOpen(true)}>
                                <Plus /> Ajukan
                            </Button>
                        )
                    }
                />
                <RequestScopeBar routeName="attendance.leave-requests.index" scope={scope} query={query} canViewAll={can.viewAll} />
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada pengajuan" />
            </div>

            <LeaveForm open={formOpen} onClose={() => setFormOpen(false)} types={types} />
            <ReviewDialog target={review} onClose={() => setReview(null)} />
            <ConfirmDialog
                open={cancelling !== null}
                onOpenChange={(open) => !open && setCancelling(null)}
                title="Batalkan pengajuan?"
                confirmLabel="Batalkan pengajuan"
                cancelLabel="Kembali"
                destructive
                onConfirm={() =>
                    cancelling &&
                    router.delete(route('attendance.leave-requests.destroy', cancelling.id), {
                        preserveScroll: true,
                        onFinish: () => setCancelling(null),
                    })
                }
            />
        </AppLayout>
    );
}

function LeaveForm({ open, onClose, types }: { open: boolean; onClose: () => void; types: Props['types'] }) {
    const today = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors, reset } = useForm<{
        type: string;
        start_date: string;
        end_date: string;
        reason: string;
        attachment: File | null;
    }>({
        type: types[0]?.value ?? '',
        start_date: today,
        end_date: today,
        reason: '',
        attachment: null,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('attendance.leave-requests.store'), {
            forceFormData: true,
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
                        <DialogTitle>Ajukan Ketidakhadiran</DialogTitle>
                        <DialogDescription>Pengajuan diproses oleh atasan/petugas SDM yang berwenang.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="leave-type">Jenis</Label>
                        <NativeSelect id="leave-type" value={data.type} onChange={(e) => setData('type', e.target.value)}>
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.type} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="leave-start">Mulai</Label>
                            <Input id="leave-start" type="date" value={data.start_date} onChange={(e) => setData('start_date', e.target.value)} />
                            <InputError message={errors.start_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="leave-end">Selesai</Label>
                            <Input
                                id="leave-end"
                                type="date"
                                min={data.start_date}
                                value={data.end_date}
                                onChange={(e) => setData('end_date', e.target.value)}
                            />
                            <InputError message={errors.end_date} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="leave-reason">Alasan</Label>
                        <Textarea id="leave-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={3} required />
                        <InputError message={errors.reason} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="leave-attachment">Lampiran (opsional, PDF/JPG/PNG maks. 4 MB)</Label>
                        <Input
                            id="leave-attachment"
                            type="file"
                            accept="application/pdf,image/jpeg,image/png"
                            onChange={(e) => setData('attachment', e.target.files?.[0] ?? null)}
                        />
                        <p className="text-muted-foreground text-xs">Contoh: surat keterangan sakit atau surat tugas.</p>
                        <InputError message={errors.attachment} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Kirim Pengajuan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
