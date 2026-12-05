import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { formatDateTime } from '@/lib/format';
import { FileText, Lock } from 'lucide-react';

export type LetterOptions = {
    categories: Array<{ id: number; code: string; name: string; restricted: boolean }>;
    urgencies: Record<string, string>;
    confidentiality: Record<string, string>;
    channels: Record<string, string>;
    statuses: Record<string, string>;
    signatories?: Array<{ id: number; name: string }>;
};

export type LetterFileRow = { id: number; kind: string; name: string; size: number; uploaded_by: string | null; created_at: string | null };
export type LetterEventRow = { id: number; event: string; note: string | null; user: string | null; created_at: string | null };

const tones: Record<string, StatusTone> = {
    registered: 'info',
    awaiting_disposition: 'warning',
    disposed: 'info',
    in_progress: 'warning',
    completed: 'success',
    archived: 'neutral',
    draft: 'neutral',
    in_review: 'warning',
    issued: 'success',
    sent: 'success',
    cancelled: 'danger',
    pending: 'warning',
    done: 'success',
};

export function LetterStatusBadge({ status, label }: { status: string; label: string }) {
    return <StatusBadge label={label} tone={tones[status] ?? 'neutral'} />;
}

export function ConfidentialityBadge({ value, label }: { value: string; label: string }) {
    if (value === 'normal') {
        return null;
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-md bg-red-100 px-1.5 py-0.5 text-[11px] font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">
            <Lock className="size-3" /> {label}
        </span>
    );
}

const eventLabels: Record<string, string> = {
    registered: 'Diregistrasi',
    updated: 'Data diperbarui',
    submitted: 'Diajukan',
    disposed: 'Didisposisikan',
    forwarded: 'Disposisi diteruskan',
    disposition_progress: 'Disposisi dalam proses',
    disposition_done: 'Disposisi selesai',
    completed: 'Selesai',
    archived: 'Diarsipkan',
    file_uploaded: 'Berkas ditambahkan',
    created: 'Draf dibuat',
    returned: 'Dikembalikan untuk perbaikan',
    issued: 'Disetujui & terbit',
    sent: 'Dikirim',
    cancelled: 'Dibatalkan',
    revision_created: 'Ralat dibuat',
};

export function LetterTimeline({ events }: { events: LetterEventRow[] }) {
    if (events.length === 0) {
        return <p className="text-muted-foreground text-sm">Belum ada riwayat.</p>;
    }

    return (
        <ol className="relative grid gap-3 border-l pl-5">
            {events.map((event) => (
                <li key={event.id} className="relative grid gap-0.5 text-sm">
                    <span
                        className="bg-primary absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-white dark:ring-neutral-950"
                        aria-hidden="true"
                    />
                    <span className="font-medium">{eventLabels[event.event] ?? event.event}</span>
                    <span className="text-muted-foreground text-xs">
                        {formatDateTime(event.created_at)}
                        {event.user && ` · ${event.user}`}
                    </span>
                    {event.note && <span className="text-muted-foreground break-words">{event.note}</span>}
                </li>
            ))}
        </ol>
    );
}

const kindLabels: Record<string, string> = { scan: 'Pindaian', attachment: 'Lampiran', signed: 'Bertanda tangan', sent_evidence: 'Bukti kirim' };

export function LetterFiles({ files }: { files: LetterFileRow[] }) {
    if (files.length === 0) {
        return <p className="text-muted-foreground text-sm">Belum ada berkas.</p>;
    }

    return (
        <ul className="grid gap-1.5">
            {files.map((file) => (
                <li key={file.id} className="flex flex-wrap items-center gap-2 text-sm">
                    <FileText className="text-muted-foreground size-4" />
                    <a href={route('letters.files.show', file.id)} className="text-primary hover:underline">
                        {file.name}
                    </a>
                    <span className="bg-muted rounded px-1.5 text-[11px]">{kindLabels[file.kind] ?? file.kind}</span>
                    <span className="text-muted-foreground text-xs">
                        {(file.size / 1024).toFixed(0)} KB · {file.uploaded_by} · {formatDateTime(file.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
