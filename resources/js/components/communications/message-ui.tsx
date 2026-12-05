import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { cn } from '@/lib/utils';
import { FlaskConical } from 'lucide-react';

export type MessageRow = {
    id: number;
    request_id: number;
    request_number: string | null;
    contact: string | null;
    to_masked: string;
    channel: string;
    channel_label: string;
    driver: string;
    simulation: boolean;
    template: string | null;
    usage_status: string;
    status: 'queued' | 'sending' | 'sent' | 'failed';
    status_label: string;
    provider_message_id: string | null;
    attempts: number;
    manual_resends: number;
    last_error: string | null;
    queued_at: string;
    sent_at: string | null;
    failed_at: string | null;
    creator: string | null;
};

const tones: Record<string, StatusTone> = { queued: 'info', sending: 'info', sent: 'success', failed: 'danger' };

export function MessageStatusBadge({ status, label, simulation }: { status: string; label: string; simulation?: boolean }) {
    return (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <StatusBadge label={label} tone={tones[status] ?? 'neutral'} />
            {simulation && <SimulationBadge />}
        </span>
    );
}

export function SimulationBadge({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-md bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-300',
                className,
            )}
            title="Dikirim melalui provider uji (mock): pesan tidak benar-benar sampai ke penerima."
        >
            <FlaskConical className="size-3" /> Simulasi
        </span>
    );
}

/** Sama dengan App\Services\Messaging\MessageRenderer::render. */
export function renderTemplate(body: string, variables: Record<string, string>): string {
    return body.replace(/\{([a-z_]+)\}/g, (match, key: string) => variables[key] ?? match);
}

/** Sama dengan MessageRenderer::smsSegments (GSM-7 160/153, Unicode 70/67). */
export function smsSegments(text: string): number {
    const unicode = /[^\n\r\x20-\x7E]/.test(text);
    const length = Array.from(text).length;
    const [single, multi] = unicode ? [70, 67] : [160, 153];

    return length <= single ? 1 : Math.ceil(length / multi);
}

export function MessagePreview({ text, channel, maxSegments }: { text: string; channel: string; maxSegments: number }) {
    const segments = smsSegments(text);
    const tooLong = channel === 'sms' && segments > maxSegments;

    return (
        <div className="grid gap-1.5">
            <div
                className={cn(
                    'max-w-md rounded-2xl rounded-tl-sm px-4 py-3 text-sm whitespace-pre-wrap shadow-xs',
                    channel === 'whatsapp' ? 'bg-emerald-50 text-emerald-950 dark:bg-emerald-950/50 dark:text-emerald-50' : 'bg-muted',
                )}
            >
                {text}
            </div>
            <p className={cn('text-xs', tooLong ? 'text-destructive' : 'text-muted-foreground')}>
                {Array.from(text).length} karakter
                {channel !== 'whatsapp' && ` · ${segments} segmen SMS${tooLong ? ` (maks. ${maxSegments})` : ''}`}
            </p>
        </div>
    );
}
