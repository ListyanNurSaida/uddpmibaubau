import { cn } from '@/lib/utils';
import { Inbox, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface EmptyStateProps {
    title?: string;
    description?: string;
    icon?: LucideIcon;
    action?: ReactNode;
    className?: string;
}

export default function EmptyState({
    title = 'Belum ada data',
    description = 'Data akan tampil di sini setelah ditambahkan.',
    icon: Icon = Inbox,
    action,
    className,
}: EmptyStateProps) {
    return (
        <div className={cn('flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-12 text-center', className)}>
            <Icon className="text-muted-foreground/50 size-10" aria-hidden="true" />
            <p className="mt-3 font-semibold">{title}</p>
            <p className="text-muted-foreground mt-1 max-w-sm text-sm">{description}</p>
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
