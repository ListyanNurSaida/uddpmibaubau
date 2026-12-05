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
import SignaturePad from '@/components/shared/signature-pad';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, Ban, CheckCircle2, CopyPlus, LoaderCircle, Pencil, Printer, Send, Truck, Undo2, Upload } from 'lucide-react';
import { useState } from 'react';

interface Props {
    letter: {
        id: number;
        number: string | null;
        letter_date: string | null;
        subject: string;
        recipient: string;
        recipient_address: string | null;
        basis: string | null;
        body: string;
        attachment_note: string | null;
        carbon_copy: string | null;
        category: string | null;
        confidentiality: string;
        confidentiality_label: string;
        status: string;
        status_label: string;
        creator: string | null;
        signatory_id: number | null;
        signatory: string | null;
        signature_url: string | null;
        signature_size: 'small' | 'medium' | 'large';
        issued_by: string | null;
        issued_at: string | null;
        sent_at: string | null;
        sent_method_label: string | null;
        sent_note: string | null;
        cancel_reason: string | null;
        version: number;
        content_hash: string | null;
        parent: { id: number; number: string | null; subject: string } | null;
        revisions: Array<{ id: number; number: string | null; status: string }>;
        number_preview: string | null;
    };
    versions: Array<{ version: number; note: string | null; user: string | null; created_at: string | null }>;
    reviews: Array<{ id: number; decision: string; note: string | null; version: number; user: string | null; created_at: string | null }>;
    files: LetterFileRow[];
    timeline: LetterEventRow[];
    options: {
        send_methods: Record<string, string>;
        signatories?: Array<{
            id: number;
            name: string;
            has_saved_signature: boolean;
            saved_signature_url: string | null;
        }>;
    };
    can: Record<'edit' | 'submit' | 'approve' | 'send' | 'archive' | 'cancel' | 'revise' | 'print' | 'upload', boolean>;
}

type Pending = 'submit' | 'approve' | 'return' | 'archive' | 'cancel' | 'revise' | null;

export default function OutgoingShow({ letter, versions, reviews, files, timeline, options, can }: Props) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>().props;
    const [pending, setPending] = useState<Pending>(null);
    const [sending, setSending] = useState(false);
    const [processing, setProcessing] = useState(false);
    const upload = useForm({ file: null as File | null, kind: letter.number ? 'signed' : 'attachment' });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Surat Keluar', href: '/letters/outgoing' },
        { title: letter.number ?? `Draf #${letter.id}`, href: `/letters/outgoing/${letter.id}` },
    ];

    const post = (name: string, payload: Record<string, unknown> = {}) =>
        router.post(route(name, letter.id), payload as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setPending(null),
            onError: () => setPending(null),
        });

    const actionError = errors.letter ?? errors.reason;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={letter.number ?? `Draf #${letter.id}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={letter.number ?? `Draf #${letter.id}`}
                    description={`${letter.category ?? 'Tanpa jenis'} · ${letter.recipient}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.print && (
                                <Button variant="outline" asChild>
                                    <Link href={route('letters.outgoing.print', letter.id)}>
                                        <Printer /> {letter.number ? 'Cetak' : 'Pratinjau cetak'}
                                    </Link>
                                </Button>
                            )}
                            {can.edit && (
                                <Button variant="outline" asChild>
                                    <Link href={route('letters.outgoing.edit', letter.id)}>
                                        <Pencil /> Ubah draf
                                    </Link>
                                </Button>
                            )}
                            {can.submit && (
                                <Button onClick={() => setPending('submit')}>
                                    <Send /> Ajukan persetujuan
                                </Button>
                            )}
                            {can.approve && (
                                <>
                                    <Button onClick={() => setPending('approve')}>
                                        <CheckCircle2 /> Setujui & terbitkan
                                    </Button>
                                    <Button variant="outline" onClick={() => setPending('return')}>
                                        <Undo2 /> Kembalikan
                                    </Button>
                                </>
                            )}
                            {can.send && (
                                <Button onClick={() => setSending(true)}>
                                    <Truck /> Catat pengiriman
                                </Button>
                            )}
                            {can.archive && (
                                <Button variant="outline" onClick={() => setPending('archive')}>
                                    <Archive /> Arsipkan
                                </Button>
                            )}
                            {can.revise && (
                                <Button variant="outline" onClick={() => setPending('revise')}>
                                    <CopyPlus /> Buat ralat
                                </Button>
                            )}
                            {can.cancel && (
                                <Button variant="ghost" className="text-destructive" onClick={() => setPending('cancel')}>
                                    <Ban /> Batalkan
                                </Button>
                            )}
                        </div>
                    }
                />

                {actionError && (
                    <p
                        role="alert"
                        className="text-destructive rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-sm dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                    >
                        {actionError}
                    </p>
                )}
                {letter.status === 'in_review' && !letter.signatory && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        {(options.signatories ?? []).length > 0 ? (
                            <>
                                Penandatangan belum dipilih di draf — dapat langsung dipilih &amp; ditandatangani saat menekan{' '}
                                <strong>Setujui &amp; terbitkan</strong>.
                            </>
                        ) : (
                            <>
                                Belum ada pejabat penandatangan surat keluar. Tambahkan di{' '}
                                <Link href={route('settings.signatories.index')} className="font-semibold underline">
                                    Pengaturan → Penandatangan
                                </Link>{' '}
                                sebelum menerbitkan.
                            </>
                        )}
                    </p>
                )}
                {letter.status === 'cancelled' && (
                    <p className="text-destructive rounded-lg border border-red-300 px-4 py-2 text-sm">
                        Dibatalkan: {letter.cancel_reason}
                        {letter.number && ' — nomor ini tidak akan dipakai ulang.'}
                    </p>
                )}
                {letter.parent && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Ralat dari{' '}
                        <Link href={route('letters.outgoing.show', letter.parent.id)} className="font-mono underline">
                            {letter.parent.number}
                        </Link>
                    </p>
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
                            <Info label="Nomor">{letter.number ?? (letter.number_preview ? `Perkiraan: ${letter.number_preview}` : null)}</Info>
                            <Info label="Tanggal surat">{letter.letter_date ? formatDate(letter.letter_date) : null}</Info>
                            <Info label="Penandatangan">
                                <div className="grid gap-1.5">
                                    <span>{letter.signatory}</span>
                                    {letter.signature_url && (
                                        <div className="bg-muted/30 inline-flex w-fit rounded-md border p-2">
                                            <img src={letter.signature_url} alt="Tanda tangan digital" className="h-20 max-w-60 object-contain" />
                                        </div>
                                    )}
                                </div>
                            </Info>
                            <Info label="Pembuat">{letter.creator}</Info>
                            <Info label="Versi">{letter.version}</Info>
                            {letter.issued_at && (
                                <Info label="Disetujui & terbit">
                                    {formatDateTime(letter.issued_at)} · {letter.issued_by}
                                </Info>
                            )}
                            {letter.sent_at && (
                                <Info label="Dikirim">
                                    {formatDateTime(letter.sent_at)} · {letter.sent_method_label}
                                    {letter.sent_note && ` — ${letter.sent_note}`}
                                </Info>
                            )}
                            {letter.content_hash && (
                                <Info label="Sidik isi final (SHA-256)">
                                    <span className="font-mono text-[11px] break-all">{letter.content_hash}</span>
                                </Info>
                            )}
                        </dl>

                        <section className="grid gap-3 rounded-xl border p-5">
                            <h2 className="font-semibold">Isi surat</h2>
                            <dl className="grid gap-3 text-sm">
                                <Info label="Kepada">
                                    <span className="whitespace-pre-line">
                                        {letter.recipient}
                                        {letter.recipient_address && `\n${letter.recipient_address}`}
                                    </span>
                                </Info>
                                {letter.basis && (
                                    <Info label="Dasar">
                                        <span className="whitespace-pre-line">{letter.basis}</span>
                                    </Info>
                                )}
                                <Info label="Isi">
                                    <span className="font-serif leading-relaxed whitespace-pre-line">{letter.body}</span>
                                </Info>
                                {letter.attachment_note && <Info label="Lampiran">{letter.attachment_note}</Info>}
                                {letter.carbon_copy && (
                                    <Info label="Tembusan">
                                        <span className="whitespace-pre-line">{letter.carbon_copy}</span>
                                    </Info>
                                )}
                            </dl>
                        </section>

                        <section className="grid gap-3 rounded-xl border p-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Berkas</h2>
                                {can.upload && (
                                    <form
                                        className="flex flex-wrap items-center gap-2"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            upload.post(route('letters.outgoing.files.store', letter.id), {
                                                preserveScroll: true,
                                                forceFormData: true,
                                                onSuccess: () => upload.setData('file', null),
                                            });
                                        }}
                                    >
                                        <NativeSelect
                                            value={upload.data.kind}
                                            onChange={(e) => upload.setData('kind', e.target.value)}
                                            aria-label="Jenis berkas"
                                            className="w-44"
                                        >
                                            <option value="attachment">Lampiran</option>
                                            {letter.number && <option value="signed">Pindaian bertanda tangan</option>}
                                        </NativeSelect>
                                        <Input
                                            type="file"
                                            className="w-52"
                                            aria-label="Berkas"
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
                            <p className="text-muted-foreground text-xs">Unggahan baru tidak menimpa berkas lama; semua versi tetap tersimpan.</p>
                        </section>

                        {(reviews.length > 0 || versions.length > 0) && (
                            <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <h2 className="font-semibold">Peninjauan</h2>
                                    {reviews.length === 0 && <p className="text-muted-foreground text-sm">Belum ada.</p>}
                                    {reviews.map((review) => (
                                        <p key={review.id} className="text-sm">
                                            <strong>{review.decision === 'approved' ? 'Disetujui' : 'Dikembalikan'}</strong> · {review.user} · v
                                            {review.version} · <span className="text-muted-foreground">{formatDateTime(review.created_at)}</span>
                                            {review.note && <span className="text-muted-foreground block">{review.note}</span>}
                                        </p>
                                    ))}
                                </div>
                                <div className="grid content-start gap-2">
                                    <h2 className="font-semibold">Versi dokumen</h2>
                                    {versions.map((version) => (
                                        <p key={version.version} className="text-sm">
                                            v{version.version} · {version.note} ·{' '}
                                            <span className="text-muted-foreground">
                                                {version.user}, {formatDateTime(version.created_at)}
                                            </span>
                                        </p>
                                    ))}
                                </div>
                            </section>
                        )}
                    </div>
                    <aside className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Riwayat</h2>
                        <LetterTimeline events={timeline} />
                        {letter.revisions.length > 0 && (
                            <div className="grid gap-1 border-t pt-3 text-sm">
                                <span className="font-medium">Ralat</span>
                                {letter.revisions.map((revision) => (
                                    <Link
                                        key={revision.id}
                                        href={route('letters.outgoing.show', revision.id)}
                                        className="text-primary hover:underline"
                                    >
                                        {revision.number ?? `Draf #${revision.id}`}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </aside>
                </div>
            </div>

            <ConfirmDialog
                open={pending === 'submit'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Ajukan untuk persetujuan?"
                description="Draf dikunci sampai disetujui atau dikembalikan pejabat berwenang."
                processing={processing}
                onConfirm={() => post('letters.outgoing.submit')}
            />
            {pending === 'approve' && (
                <ApproveDialog
                    letterId={letter.id}
                    initialSignatoryId={letter.signatory_id}
                    signatories={options.signatories ?? []}
                    onClose={() => setPending(null)}
                />
            )}
            <ConfirmDialog
                open={pending === 'return'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Kembalikan untuk perbaikan"
                description="Catatan dikirim kembali ke pembuat draf."
                requireReason
                processing={processing}
                onConfirm={(reason) => post('letters.outgoing.return', { reason })}
            />
            <ConfirmDialog
                open={pending === 'archive'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Arsipkan surat?"
                processing={processing}
                onConfirm={() => post('letters.outgoing.archive')}
            />
            <ConfirmDialog
                open={pending === 'revise'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Buat ralat?"
                description="Draf baru dibuat dengan isi yang sama dan merujuk surat ini. Surat asli tidak berubah."
                processing={processing}
                onConfirm={() => post('letters.outgoing.revise')}
            />
            <ConfirmDialog
                open={pending === 'cancel'}
                onOpenChange={(open) => !open && setPending(null)}
                title="Batalkan surat"
                description={letter.number ? 'Nomor surat tetap tercatat sebagai batal dan tidak dipakai ulang.' : 'Draf dibatalkan.'}
                destructive
                requireReason
                processing={processing}
                onConfirm={(reason) => post('letters.outgoing.cancel', { reason })}
            />
            {sending && <SendDialog letterId={letter.id} methods={options.send_methods} onClose={() => setSending(false)} />}
        </AppLayout>
    );
}

function SendDialog({ letterId, methods, onClose }: { letterId: number; methods: Record<string, string>; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ method: Object.keys(methods)[0], note: '', evidence: null as File | null });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        post(route('letters.outgoing.send', letterId), { preserveScroll: true, forceFormData: true, onSuccess: onClose });
                    }}
                    className="grid gap-4"
                >
                    <DialogHeader>
                        <DialogTitle>Catat pengiriman</DialogTitle>
                        <DialogDescription>Simpan metode, penerima, dan bukti kirim bila ada.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="s-method">Metode</Label>
                        <NativeSelect id="s-method" value={data.method} onChange={(e) => setData('method', e.target.value)}>
                            {Object.entries(methods).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="s-note">Diterima oleh / catatan</Label>
                        <Textarea id="s-note" rows={2} value={data.note} onChange={(e) => setData('note', e.target.value)} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="s-evidence">Bukti kirim (tanda terima/resi)</Label>
                        <Input
                            id="s-evidence"
                            type="file"
                            accept=".pdf,image/png,image/jpeg"
                            onChange={(e) => setData('evidence', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={errors.evidence} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Truck />} Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ApproveDialog({
    letterId,
    initialSignatoryId,
    signatories,
    onClose,
}: {
    letterId: number;
    initialSignatoryId: number | null;
    signatories: NonNullable<Props['options']['signatories']>;
    onClose: () => void;
}) {
    const defaultSignatory = initialSignatoryId ? String(initialSignatoryId) : signatories[0] ? String(signatories[0].id) : '';
    const { data, setData, post, processing, errors } = useForm({
        signatory_id: defaultSignatory,
        signature_data: '',
        use_saved_signature: false as boolean,
        signature_size: 'medium',
        note: '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const selectedSignatory = signatories.find((item) => String(item.id) === data.signatory_id);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        post(route('letters.outgoing.approve', letterId), {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                    className="grid gap-4"
                >
                    <DialogHeader>
                        <DialogTitle>Setujui &amp; Bubuhkan Tanda Tangan Digital</DialogTitle>
                        <DialogDescription>
                            Nomor surat final akan diterbitkan dan isi surat dibekukan. Gambar tanda tangan langsung pada kanvas di bawah ini (berbeda
                            di setiap persetujuan).
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="app-signatory">Pejabat Penandatangan *</Label>
                            <NativeSelect
                                id="app-signatory"
                                value={data.signatory_id}
                                onChange={(e) =>
                                    setData((current) => ({
                                        ...current,
                                        signatory_id: e.target.value,
                                        use_saved_signature: false,
                                    }))
                                }
                            >
                                <option value="">Pilih pejabat penandatangan…</option>
                                {signatories.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.signatory_id} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="app-sig-size">Ukuran Tanda Tangan di Cetak/PDF</Label>
                            <NativeSelect id="app-sig-size" value={data.signature_size} onChange={(e) => setData('signature_size', e.target.value)}>
                                <option value="small">Kecil (~72px tinggi)</option>
                                <option value="medium">Sedang (~105px tinggi) [Default]</option>
                                <option value="large">Besar (~145px tinggi)</option>
                            </NativeSelect>
                        </div>
                    </div>

                    {selectedSignatory?.has_saved_signature && (
                        <div className="grid gap-2 rounded-lg border p-3">
                            <label className="flex items-center gap-2.5 text-sm">
                                <Checkbox
                                    checked={data.use_saved_signature}
                                    onCheckedChange={(checked) => setData('use_saved_signature', checked === true)}
                                />
                                Gunakan tanda tangan tersimpan milik pejabat ini (abaikan kanvas)
                            </label>
                            {data.use_saved_signature && selectedSignatory.saved_signature_url && (
                                <div className="bg-muted/30 flex h-20 items-center justify-center rounded-md border border-dashed">
                                    <img
                                        src={selectedSignatory.saved_signature_url}
                                        alt="Tanda tangan tersimpan"
                                        className="max-h-16 object-contain"
                                    />
                                </div>
                            )}
                        </div>
                    )}

                    {!data.use_saved_signature && (
                        <div className="grid gap-1.5">
                            <SignaturePad label="Gambar Tanda Tangan Langsung" onChange={(url) => setData('signature_data', url ?? '')} />
                            <p className="text-muted-foreground text-xs">
                                Opsional jika surat akan ditandatangani basah setelah dicetak; gambar di atas menghasilkan tanda tangan digital unik
                                khusus untuk surat ini.
                            </p>
                            <InputError message={errors.signature_data} />
                        </div>
                    )}

                    <div className="grid gap-1.5">
                        <Label htmlFor="app-note">Catatan persetujuan (opsional)</Label>
                        <Textarea
                            id="app-note"
                            rows={2}
                            value={data.note}
                            onChange={(e) => setData('note', e.target.value)}
                            placeholder="Catatan untuk arsip peninjauan…"
                        />
                        <InputError message={errors.note} />
                    </div>

                    <InputError message={errorFor('letter')} />

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing || !data.signatory_id}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <CheckCircle2 />} Setujui &amp; terbitkan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
