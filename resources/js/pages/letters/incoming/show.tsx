import { Info } from '@/components/distribution/request-ui';
import InputError from '@/components/input-error';
import {
    ConfidentialityBadge,
    LetterFiles,
    LetterStatusBadge,
    LetterTimeline,
    type LetterEventRow,
    type LetterFileRow,
} from '@/components/letters/letter-ui';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Archive, CheckCircle2, CornerDownRight, LoaderCircle, Pencil, Send, Upload } from 'lucide-react';
import { useMemo, useState, type FormEventHandler } from 'react';

type Disposition = {
    id: number;
    parent_id: number | null;
    from: string | null;
    to: string | null;
    to_user_id: number;
    instruction: string;
    priority: string;
    priority_label: string;
    due_date: string | null;
    overdue: boolean;
    status: string;
    status_label: string;
    response: string | null;
    read_at: string | null;
    responded_at: string | null;
    created_at: string | null;
};

interface Props {
    letter: {
        id: number;
        agenda_number: string;
        received_at: string;
        original_number: string | null;
        original_date: string | null;
        sender: string;
        subject: string;
        category: string | null;
        urgency_label: string;
        confidentiality: string;
        confidentiality_label: string;
        status: string;
        status_label: string;
        summary: string | null;
        channel_label: string;
        received_by: string | null;
        closing_note: string | null;
    };
    files: LetterFileRow[];
    dispositions: Disposition[];
    timeline: LetterEventRow[];
    myDispositionId: number | null;
    staff: Array<{ id: number; name: string }>;
    can: Record<'update' | 'submit' | 'dispose' | 'close' | 'archive' | 'upload', boolean>;
    options: { priorities: Record<string, string>; dispositionStatuses: Record<string, string> };
}

export default function IncomingShow({ letter, files, dispositions, timeline, myDispositionId, staff, can, options }: Props) {
    const [dispose, setDispose] = useState<{ parentId: number | null } | null>(null);
    const [confirm, setConfirm] = useState<'close' | 'archive' | 'submit' | null>(null);
    const [processing, setProcessing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Surat Masuk', href: '/letters/incoming' },
        { title: letter.agenda_number, href: `/letters/incoming/${letter.id}` },
    ];
    const mine = dispositions.find((item) => item.id === myDispositionId) ?? null;
    const upload = useForm({ file: null as File | null });

    const post = (name: string, payload: Record<string, unknown> = {}) =>
        router.post(route(name, letter.id), payload as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setConfirm(null),
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={letter.agenda_number} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={letter.agenda_number}
                    description={`${letter.sender} · diterima ${formatDateTime(letter.received_at)}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.submit && (
                                <Button variant="outline" onClick={() => setConfirm('submit')}>
                                    <Send /> Ajukan disposisi
                                </Button>
                            )}
                            {can.dispose && (
                                <Button onClick={() => setDispose({ parentId: null })}>
                                    <CornerDownRight /> Disposisi
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={route('letters.incoming.edit', letter.id)}>
                                        <Pencil /> Ubah
                                    </Link>
                                </Button>
                            )}
                            {can.close && (
                                <Button variant="outline" onClick={() => setConfirm('close')}>
                                    <CheckCircle2 /> Selesai
                                </Button>
                            )}
                            {can.archive && (
                                <Button variant="outline" onClick={() => setConfirm('archive')}>
                                    <Archive /> Arsipkan
                                </Button>
                            )}
                        </div>
                    }
                />

                {mine && (
                    <MyDisposition
                        disposition={mine}
                        letterId={letter.id}
                        canForward={staff.length > 0}
                        onForward={() => setDispose({ parentId: mine.id })}
                    />
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <div className="grid content-start gap-4">
                        <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                            <div className="md:col-span-3">
                                <Info label="Perihal">
                                    <span className="flex flex-wrap items-center gap-2 text-base font-medium">
                                        {letter.subject} <ConfidentialityBadge value={letter.confidentiality} label={letter.confidentiality_label} />
                                    </span>
                                </Info>
                            </div>
                            <Info label="Status">
                                <LetterStatusBadge status={letter.status} label={letter.status_label} />
                            </Info>
                            <Info label="Nomor surat asli">{letter.original_number}</Info>
                            <Info label="Tanggal surat">{letter.original_date ? formatDate(letter.original_date) : null}</Info>
                            <Info label="Jenis">{letter.category}</Info>
                            <Info label="Sifat">{letter.urgency_label}</Info>
                            <Info label="Kanal / penerima">
                                {letter.channel_label} · {letter.received_by}
                            </Info>
                            {letter.summary && (
                                <div className="md:col-span-3">
                                    <Info label="Ringkasan">
                                        <span className="whitespace-pre-line">{letter.summary}</span>
                                    </Info>
                                </div>
                            )}
                            {letter.closing_note && (
                                <div className="md:col-span-3">
                                    <Info label="Catatan penyelesaian">{letter.closing_note}</Info>
                                </div>
                            )}
                        </dl>

                        <section className="grid gap-3 rounded-xl border p-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Pindaian & lampiran</h2>
                                {can.upload && (
                                    <form
                                        className="flex items-center gap-2"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            upload.post(route('letters.incoming.files.store', letter.id), {
                                                preserveScroll: true,
                                                forceFormData: true,
                                                onSuccess: () => upload.reset(),
                                            });
                                        }}
                                    >
                                        <Input
                                            type="file"
                                            accept=".pdf,image/png,image/jpeg"
                                            className="w-56"
                                            aria-label="Tambah berkas"
                                            onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                        />
                                        <Button type="submit" size="sm" variant="outline" disabled={upload.processing || !upload.data.file}>
                                            <Upload /> Unggah
                                        </Button>
                                    </form>
                                )}
                            </div>
                            <InputError message={upload.errors.file} />
                            <LetterFiles files={files} />
                        </section>

                        <section className="grid gap-2">
                            <h2 className="font-semibold">Disposisi</h2>
                            {dispositions.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Belum ada disposisi.</p>
                            ) : (
                                <ul className="divide-y rounded-xl border text-sm">
                                    {dispositions.map((item) => (
                                        <li key={item.id} className={cn('grid gap-1 px-4 py-3', item.parent_id && 'pl-10')}>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {item.from} → {item.to}
                                                </span>
                                                <span className="text-muted-foreground text-xs">{formatDateTime(item.created_at)}</span>
                                                <span
                                                    className={cn(
                                                        'rounded px-1.5 text-xs',
                                                        item.status === 'done'
                                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                                            : 'bg-muted',
                                                    )}
                                                >
                                                    {item.status_label}
                                                </span>
                                                {item.due_date && (
                                                    <span
                                                        className={cn(
                                                            'text-xs',
                                                            item.overdue ? 'text-destructive font-semibold' : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        Tenggat {formatDate(item.due_date)}
                                                    </span>
                                                )}
                                                {item.priority !== 'normal' && (
                                                    <span className="text-destructive text-xs">{item.priority_label}</span>
                                                )}
                                            </div>
                                            <p className="whitespace-pre-line">{item.instruction}</p>
                                            {item.response && (
                                                <p className="text-muted-foreground text-xs">
                                                    Tindak lanjut ({formatDateTime(item.responded_at)}): {item.response}
                                                </p>
                                            )}
                                            {!item.read_at && <p className="text-muted-foreground text-[11px]">Belum dibuka penerima</p>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                    <aside className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Riwayat</h2>
                        <LetterTimeline events={timeline} />
                    </aside>
                </div>
            </div>

            {dispose && (
                <DisposeDialog
                    letterId={letter.id}
                    parentId={dispose.parentId}
                    staff={staff}
                    priorities={options.priorities}
                    onClose={() => setDispose(null)}
                />
            )}
            <ConfirmDialog
                open={confirm === 'submit'}
                onOpenChange={(open) => !open && setConfirm(null)}
                title="Ajukan untuk disposisi?"
                description="Surat ditandai menunggu disposisi Kepala UDD/pejabat berwenang."
                processing={processing}
                onConfirm={() => post('letters.incoming.submit')}
            />
            <ConfirmDialog
                open={confirm === 'close'}
                onOpenChange={(open) => !open && setConfirm(null)}
                title="Tandai surat selesai"
                description="Isi catatan penyelesaian. Surat selesai tidak dapat diubah lagi."
                requireReason
                processing={processing}
                onConfirm={(reason) => post('letters.incoming.close', { reason })}
            />
            <ConfirmDialog
                open={confirm === 'archive'}
                onOpenChange={(open) => !open && setConfirm(null)}
                title="Arsipkan surat?"
                processing={processing}
                onConfirm={() => post('letters.incoming.archive')}
            />
        </AppLayout>
    );
}

function MyDisposition({
    disposition,
    letterId,
    canForward,
    onForward,
}: {
    disposition: Disposition;
    letterId: number;
    canForward: boolean;
    onForward: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        status: disposition.status === 'done' ? 'done' : 'in_progress',
        response: disposition.response ?? '',
    });

    if (disposition.status === 'done') {
        return (
            <p className="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                Disposisi untuk Anda sudah diselesaikan: {disposition.response}
            </p>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                post(route('letters.dispositions.respond', disposition.id), { preserveScroll: true });
            }}
            className="grid gap-3 rounded-xl border border-sky-300 bg-sky-50 p-4 dark:bg-sky-950/30"
        >
            <div>
                <p className="text-sm font-semibold">Disposisi untuk Anda dari {disposition.from}</p>
                <p className="text-sm whitespace-pre-line">{disposition.instruction}</p>
                {disposition.due_date && (
                    <p className={cn('text-xs', disposition.overdue && 'text-destructive font-semibold')}>
                        Tenggat {formatDate(disposition.due_date)}
                    </p>
                )}
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`resp-${letterId}`}>Catatan / hasil tindak lanjut</Label>
                <Textarea id={`resp-${letterId}`} rows={2} value={data.response} onChange={(e) => setData('response', e.target.value)} />
                <InputError message={errors.response} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" variant="outline" disabled={processing} onClick={() => setData('status', 'in_progress')}>
                    Simpan progres
                </Button>
                <Button type="submit" disabled={processing} onClick={() => setData('status', 'done')}>
                    <CheckCircle2 /> Selesaikan
                </Button>
                {canForward && (
                    <Button type="button" variant="ghost" onClick={onForward}>
                        <CornerDownRight /> Teruskan
                    </Button>
                )}
            </div>
        </form>
    );
}

function DisposeDialog({
    letterId,
    parentId,
    staff,
    priorities,
    onClose,
}: {
    letterId: number;
    parentId: number | null;
    staff: Array<{ id: number; name: string }>;
    priorities: Record<string, string>;
    onClose: () => void;
}) {
    const [search, setSearch] = useState('');
    const { data, setData, post, processing, errors } = useForm({
        parent_id: parentId ? String(parentId) : '',
        recipient_ids: [] as number[],
        instruction: '',
        priority: 'normal',
        due_date: '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const filtered = useMemo(() => staff.filter((item) => item.name.toLowerCase().includes(search.toLowerCase())).slice(0, 50), [staff, search]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('letters.incoming.dispose', letterId), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{parentId ? 'Teruskan disposisi' : 'Beri disposisi'}</DialogTitle>
                        <DialogDescription>Penerima mendapat notifikasi berisi nomor agenda dan tenggat (tanpa perihal).</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="d-search">Penerima *</Label>
                        <Input id="d-search" placeholder="Cari nama pegawai…" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <ul className="max-h-48 overflow-y-auto rounded-md border">
                            {filtered.map((item) => (
                                <li key={item.id}>
                                    <label className="hover:bg-muted flex items-center gap-2 px-3 py-1.5 text-sm">
                                        <Checkbox
                                            checked={data.recipient_ids.includes(item.id)}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'recipient_ids',
                                                    checked === true
                                                        ? [...data.recipient_ids, item.id]
                                                        : data.recipient_ids.filter((id) => id !== item.id),
                                                )
                                            }
                                        />
                                        {item.name}
                                    </label>
                                </li>
                            ))}
                        </ul>
                        <p className="text-muted-foreground text-xs">{data.recipient_ids.length} dipilih</p>
                        <InputError message={errors.recipient_ids} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="d-instruction">Instruksi *</Label>
                        <Textarea id="d-instruction" rows={3} value={data.instruction} onChange={(e) => setData('instruction', e.target.value)} />
                        <InputError message={errors.instruction} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="d-priority">Prioritas</Label>
                            <NativeSelect id="d-priority" value={data.priority} onChange={(e) => setData('priority', e.target.value)}>
                                {Object.entries(priorities).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="d-due">Tenggat</Label>
                            <Input id="d-due" type="date" value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} />
                            <InputError message={errors.due_date} />
                        </div>
                    </div>
                    <InputError message={errorFor('letter')} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing || data.recipient_ids.length === 0}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Send />} Kirim disposisi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
