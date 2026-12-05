import { MessagePreview, renderTemplate } from '@/components/communications/message-ui';
import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, router, useForm } from '@inertiajs/react';
import { Archive, Check, CopyPlus, Eye, LoaderCircle, Pencil, Plus, Send, X } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

type Template = {
    id: number;
    code: string;
    version: number;
    name: string;
    channel: string;
    body: string;
    provider_template_name: string | null;
    status: string;
    status_label: string;
    review_note: string | null;
    creator: string | null;
    reviewer: string | null;
    reviewed_at: string | null;
    updated_at: string | null;
    is_mine: boolean;
} & Record<string, unknown>;

interface Props {
    records: Paginated<Template>;
    query: TableQuery;
    placeholders: Record<string, string>;
    statuses: Record<string, string>;
    channels: Record<string, string>;
    smsMaxSegments: number;
    sample: Record<string, string>;
    can: { create: boolean; update: boolean; approve: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Komunikasi Penerima', href: '/communications' },
    { title: 'Template Pesan', href: '/communications/templates' },
];

const tones: Record<string, StatusTone> = { draft: 'neutral', pending: 'warning', approved: 'success', rejected: 'danger', archived: 'neutral' };

type Pending = { type: 'submit' | 'approve' | 'reject' | 'revise' | 'archive'; template: Template };

export default function Templates({ records, query, placeholders, statuses, channels, smsMaxSegments, sample, can }: Props) {
    const [editing, setEditing] = useState<Template | 'new' | null>(null);
    const [viewing, setViewing] = useState<Template | null>(null);
    const [pending, setPending] = useState<Pending | null>(null);
    const [processing, setProcessing] = useState(false);
    const [status, setStatus] = useState(String(query.status ?? ''));

    const run = (reason?: string) => {
        if (!pending) {
            return;
        }

        router.post(route(`message-templates.${pending.type}`, pending.template.id), reason !== undefined ? { reason } : {}, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setPending(null),
        });
    };

    const columns: DataTableColumn<Template>[] = [
        {
            key: 'code',
            header: 'Kode',
            sortable: true,
            cell: (row) => (
                <span className="font-mono text-xs font-semibold">
                    {row.code} <span className="text-muted-foreground">v{row.version}</span>
                </span>
            ),
        },
        { key: 'name', header: 'Nama', sortable: true, cell: (row) => <span className="text-sm">{row.name}</span> },
        { key: 'channel', header: 'Kanal', cell: (row) => <span className="text-sm">{channels[row.channel] ?? row.channel}</span> },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-1">
                    <StatusBadge label={row.status_label} tone={tones[row.status] ?? 'neutral'} />
                    {row.status === 'rejected' && row.review_note && <span className="text-destructive text-xs">{row.review_note}</span>}
                </div>
            ),
        },
        {
            key: 'updated_at',
            header: 'Diperbarui',
            sortable: true,
            cell: (row) => (
                <span className="text-muted-foreground text-xs">
                    {formatDateTime(row.updated_at)}
                    <br />
                    {row.creator}
                    {row.reviewer && ` · ditinjau ${row.reviewer}`}
                </span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex flex-wrap justify-end gap-1">
                    <Button size="icon" variant="ghost" onClick={() => setViewing(row)} aria-label={`Pratinjau ${row.code}`}>
                        <Eye />
                    </Button>
                    {can.update && ['draft', 'rejected'].includes(row.status) && (
                        <>
                            <Button size="icon" variant="ghost" onClick={() => setEditing(row)} aria-label={`Ubah ${row.code}`}>
                                <Pencil />
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setPending({ type: 'submit', template: row })}>
                                <Send /> Ajukan
                            </Button>
                        </>
                    )}
                    {can.approve && row.status === 'pending' && !row.is_mine && (
                        <>
                            <Button size="sm" variant="ghost" onClick={() => setPending({ type: 'approve', template: row })}>
                                <Check /> Setujui
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() => setPending({ type: 'reject', template: row })}
                            >
                                <X /> Tolak
                            </Button>
                        </>
                    )}
                    {can.approve && row.status === 'pending' && row.is_mine && (
                        <span className="text-muted-foreground self-center text-xs">Menunggu peninjau lain</span>
                    )}
                    {can.update && row.status === 'approved' && (
                        <Button size="sm" variant="ghost" onClick={() => setPending({ type: 'revise', template: row })}>
                            <CopyPlus /> Revisi
                        </Button>
                    )}
                    {can.approve && row.status === 'approved' && (
                        <Button
                            size="icon"
                            variant="ghost"
                            onClick={() => setPending({ type: 'archive', template: row })}
                            aria-label={`Arsipkan ${row.code}`}
                        >
                            <Archive />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const confirmText: Record<Pending['type'], { title: string; description: string; label: string; reason?: boolean; destructive?: boolean }> = {
        submit: { title: 'Ajukan template?', description: 'Template dikunci dan menunggu persetujuan pengguna lain.', label: 'Ajukan' },
        approve: {
            title: 'Setujui template?',
            description:
                'Pastikan isi tidak memuat diagnosis, hasil pemeriksaan, identitas donor, atau janji klinis. Template disetujui dapat dipakai mengirim pesan.',
            label: 'Setujui',
        },
        reject: { title: 'Tolak template', description: 'Catatan dikirim kembali ke pembuat.', label: 'Tolak', reason: true, destructive: true },
        revise: {
            title: 'Buat revisi?',
            description: 'Draf versi baru dibuat. Versi saat ini tetap dipakai sampai revisi disetujui.',
            label: 'Buat revisi',
        },
        archive: {
            title: 'Arsipkan template',
            description: 'Template tidak dapat dipakai lagi untuk pesan baru.',
            label: 'Arsipkan',
            reason: true,
            destructive: true,
        },
    };
    const current = pending ? confirmText[pending.type] : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Template Pesan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Template Pesan"
                    description="Hanya template yang disetujui pengguna lain yang dapat dipakai. Isi pesan bersifat informatif, tanpa data klinis atau identitas donor."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Template baru
                            </Button>
                        )
                    }
                />
                <FilterBar
                    search={String(query.search ?? '')}
                    searchPlaceholder="Kode atau nama…"
                    onSearch={(search) =>
                        router.get(route('message-templates.index'), { search, status, page: 1 }, { preserveState: true, replace: true })
                    }
                    onReset={() => router.get(route('message-templates.index'))}
                >
                    <div className="grid gap-1.5 md:w-48">
                        <Label htmlFor="t-status">Status</Label>
                        <NativeSelect id="t-status" value={status} onChange={(e) => setStatus(e.target.value)}>
                            <option value="">Semua (kecuali arsip)</option>
                            {Object.entries(statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </FilterBar>
                <DataTable
                    columns={columns}
                    data={records}
                    query={query}
                    emptyTitle="Belum ada template"
                    emptyDescription="Buat template pemberitahuan penggunaan darah."
                />
            </div>

            {editing && (
                <TemplateDialog
                    template={editing === 'new' ? null : editing}
                    channels={channels}
                    placeholders={placeholders}
                    sample={sample}
                    smsMaxSegments={smsMaxSegments}
                    onClose={() => setEditing(null)}
                />
            )}
            <Dialog open={viewing !== null} onOpenChange={(open) => !open && setViewing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {viewing?.code} v{viewing?.version} — {viewing?.name}
                        </DialogTitle>
                        <DialogDescription>Pratinjau dengan data contoh.</DialogDescription>
                    </DialogHeader>
                    {viewing && (
                        <>
                            <MessagePreview
                                text={renderTemplate(viewing.body, sample)}
                                channel={viewing.channel === 'whatsapp' ? 'whatsapp' : 'sms'}
                                maxSegments={smsMaxSegments}
                            />
                            {viewing.provider_template_name && (
                                <p className="text-muted-foreground text-xs">Nama template di provider: {viewing.provider_template_name}</p>
                            )}
                        </>
                    )}
                </DialogContent>
            </Dialog>
            {current && (
                <ConfirmDialog
                    open={pending !== null}
                    onOpenChange={(open) => !open && setPending(null)}
                    title={`${current.title} (${pending?.template.code})`}
                    description={current.description}
                    confirmLabel={current.label}
                    requireReason={current.reason}
                    destructive={current.destructive}
                    processing={processing}
                    onConfirm={(reason) => run(current.reason ? reason : undefined)}
                />
            )}
        </AppLayout>
    );
}

function TemplateDialog({
    template,
    channels,
    placeholders,
    sample,
    smsMaxSegments,
    onClose,
}: {
    template: Template | null;
    channels: Record<string, string>;
    placeholders: Record<string, string>;
    sample: Record<string, string>;
    smsMaxSegments: number;
    onClose: () => void;
}) {
    const bodyRef = useRef<HTMLTextAreaElement>(null);
    const { data, setData, post, put, processing, errors } = useForm({
        code: template?.code ?? '',
        name: template?.name ?? '',
        channel: template?.channel ?? 'both',
        body: template?.body ?? '',
        provider_template_name: template?.provider_template_name ?? '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const insert = (key: string) => {
        const element = bodyRef.current;
        const token = `{${key}}`;

        if (!element) {
            setData('body', data.body + token);

            return;
        }

        const start = element.selectionStart ?? data.body.length;
        const end = element.selectionEnd ?? data.body.length;
        setData('body', data.body.slice(0, start) + token + data.body.slice(end));
        requestAnimationFrame(() => {
            element.focus();
            element.setSelectionRange(start + token.length, start + token.length);
        });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (template) {
            put(route('message-templates.update', template.id), options);
        } else {
            post(route('message-templates.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{template ? `Ubah ${template.code} v${template.version}` : 'Template baru'}</DialogTitle>
                        <DialogDescription>
                            Gunakan placeholder di bawah; nilai lain (diagnosis, golongan darah, identitas donor) tidak tersedia.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 md:grid-cols-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="tpl-code">Kode *</Label>
                            <Input
                                id="tpl-code"
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value)}
                                disabled={template !== null}
                                placeholder="INFO_PAKAI"
                            />
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-1.5 md:col-span-2">
                            <Label htmlFor="tpl-name">Nama *</Label>
                            <Input id="tpl-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tpl-channel">Kanal *</Label>
                            <NativeSelect id="tpl-channel" value={data.channel} onChange={(e) => setData('channel', e.target.value)}>
                                {Object.entries(channels).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5 md:col-span-2">
                            <Label htmlFor="tpl-provider">Nama template di provider WhatsApp (bila diwajibkan provider)</Label>
                            <Input
                                id="tpl-provider"
                                value={data.provider_template_name}
                                onChange={(e) => setData('provider_template_name', e.target.value)}
                                placeholder="info_penggunaan_darah"
                            />
                            <InputError message={errors.provider_template_name} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="tpl-body">Isi pesan *</Label>
                        <div className="flex flex-wrap gap-1">
                            {Object.entries(placeholders).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => insert(key)}
                                    title={label}
                                    className="bg-muted hover:bg-accent rounded-md px-2 py-0.5 font-mono text-xs"
                                >
                                    {`{${key}}`}
                                </button>
                            ))}
                        </div>
                        <Textarea id="tpl-body" ref={bodyRef} rows={6} value={data.body} onChange={(e) => setData('body', e.target.value)} />
                        <InputError message={errors.body ?? errorFor('template')} />
                    </div>
                    <div className="grid gap-1.5">
                        <span className="text-sm font-medium">Pratinjau (data contoh)</span>
                        <MessagePreview
                            text={renderTemplate(data.body, sample)}
                            channel={data.channel === 'whatsapp' ? 'whatsapp' : 'sms'}
                            maxSegments={smsMaxSegments}
                        />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Check />} Simpan draf
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
