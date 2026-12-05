import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { formatDate } from '@/lib/format';

const componentStatuses: Record<string, { label: string; tone: StatusTone }> = {
    quarantine: { label: 'Karantina', tone: 'info' },
    released: { label: 'Tersedia', tone: 'success' },
    unfit: { label: 'Tidak layak', tone: 'danger' },
    expired: { label: 'Kedaluwarsa', tone: 'danger' },
    distributed: { label: 'Didistribusikan', tone: 'neutral' },
    discarded: { label: 'Dimusnahkan', tone: 'neutral' },
    written_off: { label: 'Dihapusbukukan', tone: 'neutral' },
};

export function ComponentStatusBadge({ status, expired }: { status: string; expired?: boolean }) {
    if (expired && (status === 'released' || status === 'quarantine')) {
        return <StatusBadge label="Lewat kedaluwarsa" tone="danger" />;
    }

    const item = componentStatuses[status] ?? { label: status, tone: 'neutral' as StatusTone };

    return <StatusBadge label={item.label} tone={item.tone} />;
}

const labStatuses: Record<string, { label: string; tone: StatusTone }> = {
    pending: { label: 'Belum ada hasil', tone: 'neutral' },
    pass: { label: 'Memenuhi syarat', tone: 'success' },
    fail: { label: 'Tidak memenuhi syarat', tone: 'danger' },
    submitted: { label: 'Menunggu validasi', tone: 'warning' },
    validated: { label: 'Tervalidasi', tone: 'success' },
    rejected: { label: 'Dikembalikan', tone: 'neutral' },
};

export function LabStatusBadge({ status }: { status: string }) {
    const item = labStatuses[status] ?? { label: status, tone: 'neutral' as StatusTone };

    return <StatusBadge label={item.label} tone={item.tone} />;
}

/** Selisih hari menuju kedaluwarsa (negatif = sudah lewat). */
export function daysUntil(iso: string): number {
    return Math.floor((new Date(iso).getTime() - Date.now()) / 86_400_000);
}

export function ExpiryText({ iso, nearDays }: { iso: string; nearDays: number }) {
    const days = daysUntil(iso);
    const date = formatDate(iso);

    if (days < 0) {
        return <span className="text-destructive font-medium">{date} (lewat)</span>;
    }

    if (days <= nearDays) {
        return (
            <span className="font-medium text-amber-700 dark:text-amber-300">
                {date} ({days === 0 ? 'hari ini' : `${days} hari`})
            </span>
        );
    }

    return <span>{date}</span>;
}
