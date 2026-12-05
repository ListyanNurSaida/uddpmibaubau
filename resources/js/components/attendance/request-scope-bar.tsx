import NativeSelect from '@/components/shared/native-select';
import { cn } from '@/lib/utils';
import { type TableQuery } from '@/types/pagination';
import { router } from '@inertiajs/react';

interface Props {
    routeName: string;
    scope: 'mine' | 'all';
    query: TableQuery;
    canViewAll: boolean;
}

const statuses = [
    { value: '', label: 'Semua status' },
    { value: 'pending', label: 'Menunggu' },
    { value: 'approved', label: 'Disetujui' },
    { value: 'rejected', label: 'Ditolak' },
];

/** Tab "Pengajuan Saya / Semua Pengajuan" dan filter status. */
export default function RequestScopeBar({ routeName, scope, query, canViewAll }: Props) {
    const visit = (changes: Partial<TableQuery>) =>
        router.get(route(routeName), { ...query, ...changes, page: 1 }, { preserveState: true, replace: true });

    return (
        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            {canViewAll ? (
                <div className="flex gap-1 border-b" role="tablist">
                    {(['mine', 'all'] as const).map((value) => (
                        <button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={scope === value}
                            onClick={() => visit({ scope: value })}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                                scope === value ? 'border-primary text-primary' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {value === 'mine' ? 'Pengajuan Saya' : 'Semua Pengajuan'}
                        </button>
                    ))}
                </div>
            ) : (
                <span />
            )}
            <NativeSelect
                className="md:w-48"
                value={String(query.status ?? '')}
                onChange={(event) => visit({ status: event.target.value })}
                aria-label="Filter status"
            >
                {statuses.map((status) => (
                    <option key={status.value} value={status.value}>
                        {status.label}
                    </option>
                ))}
            </NativeSelect>
        </div>
    );
}

export function approvalTone(status: string): 'warning' | 'success' | 'danger' {
    return status === 'approved' ? 'success' : status === 'rejected' ? 'danger' : 'warning';
}
