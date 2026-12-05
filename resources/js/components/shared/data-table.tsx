import EmptyState from '@/components/shared/empty-state';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { type ReactNode, useState } from 'react';

export interface DataTableColumn<T> {
    key: string;
    header: string;
    /** Isi sel; default menampilkan row[key]. */
    cell?: (row: T) => ReactNode;
    /** Kolom dapat diurutkan di server (nilai dikirim sebagai `sort`). */
    sortable?: boolean;
    className?: string;
}

interface DataTableProps<T> {
    columns: DataTableColumn<T>[];
    data: Paginated<T>;
    /** Query aktif dari server (filter, sort, per_page) agar navigasi mempertahankannya. */
    query?: TableQuery;
    /** Override pilihan show entries; bawaan mengikuti pengaturan global (Pengaturan > Sistem). */
    perPageOptions?: Array<number | 'all'>;
    rowKey?: (row: T) => string | number;
    emptyTitle?: string;
    emptyDescription?: string;
    /** Data partial reload Inertia (contoh: ['users']). */
    only?: string[];
}

/**
 * Tabel bersama dengan pagination, sorting, dan show entries di sisi server.
 * Semua halaman tabel wajib memakai komponen ini (task.md bagian 0).
 */
export default function DataTable<T extends Record<string, unknown>>({
    columns,
    data,
    query = {},
    perPageOptions,
    rowKey = (row) => (row.id as string | number) ?? JSON.stringify(row),
    emptyTitle,
    emptyDescription,
    only,
}: DataTableProps<T>) {
    const [loading, setLoading] = useState(false);
    const { table } = usePage<SharedData>().props;
    const rawOptions = Array.isArray(table?.options) ? table.options : [10, 25, 50, 100];
    const allowAll = Boolean(table?.allow_all);
    const maxRows = table?.max_rows ?? 500;
    const options: Array<number | 'all'> = perPageOptions ?? [...rawOptions, ...(allowAll ? (['all'] as const) : [])];
    const currentPerPage =
        query.per_page === 'all' && allowAll ? 'all' : options.includes(Number(query.per_page)) ? Number(query.per_page) : data.per_page;

    const visit = (changes: Partial<TableQuery>) => {
        router.get(
            window.location.pathname,
            { ...query, ...changes },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const toggleSort = (key: string) => {
        const direction = query.sort === key && query.direction === 'asc' ? 'desc' : 'asc';
        visit({ sort: key, direction, page: 1 });
    };

    const SortIcon = ({ columnKey }: { columnKey: string }) => {
        if (query.sort !== columnKey) {
            return <ArrowUpDown className="size-3.5 opacity-50" />;
        }

        return query.direction === 'desc' ? <ArrowDown className="size-3.5" /> : <ArrowUp className="size-3.5" />;
    };

    return (
        <div className="grid gap-3">
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    className={cn('px-4 py-3 font-medium whitespace-nowrap', column.className)}
                                    aria-sort={query.sort === column.key ? (query.direction === 'desc' ? 'descending' : 'ascending') : undefined}
                                >
                                    {column.sortable ? (
                                        <button
                                            type="button"
                                            className="hover:text-primary inline-flex items-center gap-1.5"
                                            onClick={() => toggleSort(column.key)}
                                        >
                                            {column.header}
                                            <SortIcon columnKey={column.key} />
                                        </button>
                                    ) : (
                                        column.header
                                    )}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {loading &&
                            Array.from({ length: Math.min(data.per_page, 5) }).map((_, index) => (
                                <tr key={`skeleton-${index}`} className="border-t">
                                    {columns.map((column) => (
                                        <td key={column.key} className="px-4 py-3">
                                            <Skeleton className="h-4 w-full" />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        {!loading &&
                            data.data.map((row) => (
                                <tr key={rowKey(row)} className="hover:bg-muted/30 border-t transition-colors">
                                    {columns.map((column) => (
                                        <td key={column.key} className={cn('px-4 py-3', column.className)}>
                                            {column.cell ? column.cell(row) : String(row[column.key] ?? '-')}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                    </tbody>
                </table>
                {!loading && data.data.length === 0 && <EmptyState title={emptyTitle} description={emptyDescription} className="m-4" />}
            </div>

            <div className="flex flex-col gap-3 text-sm md:flex-row md:items-center md:justify-between">
                <div className="text-muted-foreground flex items-center gap-2">
                    <span>Tampilkan</span>
                    <Select
                        value={String(query.per_page ?? data.per_page)}
                        onValueChange={(value) => visit({ per_page: value === 'all' ? 'all' : Number(value), page: 1 })}
                    >
                        <SelectTrigger className="h-8 w-24" aria-label="Jumlah baris per halaman">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {options.map((option) => (
                                <SelectItem key={option} value={String(option)}>
                                    {option === 'all' ? `Semua (maks. ${formatNumber(maxRows)})` : option}
                                </SelectItem>
                            ))}
                            {!options.includes(currentPerPage) && <SelectItem value={String(currentPerPage)}>{currentPerPage}</SelectItem>}
                        </SelectContent>
                    </Select>
                    <span>
                        {data.total > 0 ? `${formatNumber(data.from)}–${formatNumber(data.to)} dari ${formatNumber(data.total)} data` : '0 data'}
                    </span>
                </div>

                <div className="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={data.current_page <= 1 || loading}
                        onClick={() => visit({ page: data.current_page - 1 })}
                    >
                        <ChevronLeft />
                        Sebelumnya
                    </Button>
                    <span className="text-muted-foreground">
                        Hal. {data.current_page} / {Math.max(data.last_page, 1)}
                    </span>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={data.current_page >= data.last_page || loading}
                        onClick={() => visit({ page: data.current_page + 1 })}
                    >
                        Berikutnya
                        <ChevronRight />
                    </Button>
                </div>
            </div>
        </div>
    );
}
