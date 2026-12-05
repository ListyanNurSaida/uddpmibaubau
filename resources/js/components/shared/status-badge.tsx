import { cn } from '@/lib/utils';

export type StatusTone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

const toneClasses: Record<StatusTone, string> = {
    neutral: 'bg-muted text-muted-foreground',
    info: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
    success: 'bg-stock-safe-bg text-stock-safe dark:bg-green-950 dark:text-green-300',
    warning: 'bg-stock-low-bg text-stock-low dark:bg-amber-950 dark:text-amber-300',
    danger: 'bg-stock-critical-bg text-stock-critical dark:bg-red-950 dark:text-red-300',
};

interface StatusBadgeProps {
    label: string;
    tone?: StatusTone;
    className?: string;
}

/** Badge status seragam untuk seluruh modul (draft, menunggu, disetujui, ditolak, dll). */
export default function StatusBadge({ label, tone = 'neutral', className }: StatusBadgeProps) {
    return (
        <span className={cn('inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium', toneClasses[tone], className)}>
            <span className="size-1.5 rounded-full bg-current" aria-hidden="true" />
            {label}
        </span>
    );
}
