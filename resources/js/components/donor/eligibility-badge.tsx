import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { formatDate } from '@/lib/format';

const labels: Record<string, { label: string; tone: StatusTone }> = {
    unknown: { label: 'Belum diskrining', tone: 'neutral' },
    eligible: { label: 'Layak', tone: 'success' },
    temporarily_deferred: { label: 'Ditangguhkan', tone: 'warning' },
    permanently_deferred: { label: 'Tidak layak', tone: 'danger' },
    deferral_ended: { label: 'Penangguhan berakhir', tone: 'info' },
};

export default function EligibilityBadge({ status, deferredUntil }: { status: string; deferredUntil?: string | null }) {
    const item = labels[status] ?? { label: status, tone: 'neutral' as StatusTone };
    const suffix = status === 'temporarily_deferred' && deferredUntil ? ` s.d. ${formatDate(deferredUntil)}` : '';

    return <StatusBadge label={item.label + suffix} tone={item.tone} />;
}

export const decisionTone: Record<string, StatusTone> = {
    eligible: 'success',
    temporarily_deferred: 'warning',
    permanently_deferred: 'danger',
};
