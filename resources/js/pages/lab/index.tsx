import ScanInput from '@/components/donor/scan-input';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import PageHeader from '@/components/shared/page-header';
import { LabStatusBadge } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, FlaskConical } from 'lucide-react';

interface Row extends Record<string, unknown> {
    id: number;
    bag_number: string;
    collected_at: string;
    lab_status: string;
    blood_group: string | null;
    declared_group: string | null;
    donation_number: string;
    latest_test: { id: number; status: string; entered_by: string | null } | null;
}

interface Props {
    tab: string;
    tabs: Record<string, string>;
    counts: { pending: number; submitted: number };
    records: Paginated<Row>;
    query: TableQuery;
    parametersConfigured: boolean;
    can: { create: boolean; approve: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Laboratorium', href: '/lab' }];

export default function LabIndex({ tab, tabs, counts, records, query, parametersConfigured, can }: Props) {
    const columns: DataTableColumn<Row>[] = [
        {
            key: 'bag_number',
            header: 'No. Kantong',
            sortable: true,
            cell: (row) => <span className="font-mono text-xs font-semibold">{row.bag_number}</span>,
        },
        {
            key: 'collected_at',
            header: 'Diambil',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.collected_at)}</span>,
        },
        {
            key: 'group',
            header: 'Gol. darah',
            cell: (row) =>
                row.blood_group ? (
                    <span className="font-semibold">{row.blood_group}</span>
                ) : (
                    <span className="text-muted-foreground text-sm">Pengakuan: {row.declared_group ?? '?'}</span>
                ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="grid gap-0.5">
                    <LabStatusBadge status={row.latest_test?.status === 'submitted' ? 'submitted' : row.lab_status} />
                    {row.latest_test?.status === 'submitted' && row.latest_test.entered_by && (
                        <span className="text-muted-foreground text-xs">diinput {row.latest_test.entered_by}</span>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex justify-end gap-2">
                    {row.latest_test && (
                        <Button size="sm" variant={row.latest_test.status === 'submitted' && can.approve ? 'default' : 'outline'} asChild>
                            <Link href={route('lab.tests.show', row.latest_test.id)}>
                                {row.latest_test.status === 'submitted' && can.approve ? 'Validasi' : 'Lihat'}
                            </Link>
                        </Button>
                    )}
                    {can.create && tab === 'pending' && (
                        <Button size="sm" asChild>
                            <Link href={route('lab.tests.create', row.id)}>Input hasil</Link>
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laboratorium" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Laboratorium"
                    description="Konfirmasi golongan darah dan uji saring per kantong. Hasil divalidasi oleh petugas yang berbeda dari penginput."
                />

                {!parametersConfigured && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Belum ada parameter uji wajib rilis. Atur di <strong>Pengaturan → Parameter Laboratorium</strong> sesuai SOP; sebelum itu
                            hasil tidak dapat divalidasi dan produk tidak dapat dirilis.
                        </p>
                    </div>
                )}

                <div className="grid gap-1.5 md:max-w-md">
                    <Label htmlFor="scan-lab">Pindai kantong</Label>
                    <ScanInput
                        id="scan-lab"
                        placeholder="Nomor kantong…"
                        submitLabel="Cari"
                        onScan={(code) => router.get(route('lab.index'), { ...query, search: code, page: 1 })}
                    />
                </div>

                <div className="flex gap-1 border-b">
                    {Object.entries(tabs).map(([key, label]) => (
                        <Link
                            key={key}
                            href={route('lab.index', { tab: key })}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm',
                                tab === key
                                    ? 'border-primary text-primary font-medium'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {label}
                            {key in counts && <span className="ml-1.5 text-xs">({counts[key as keyof typeof counts]})</span>}
                        </Link>
                    ))}
                </div>

                <DataTable
                    columns={columns}
                    data={records}
                    query={query}
                    emptyTitle="Tidak ada kantong pada daftar ini"
                    emptyDescription={tab === 'pending' ? 'Kantong muncul di sini setelah pengambilan darah dicatat selesai.' : undefined}
                />
                <p className="text-muted-foreground flex items-center gap-2 text-xs">
                    <FlaskConical className="size-3.5" /> Hasil laboratorium adalah data kesehatan pendonor; identitas pendonor tidak ditampilkan pada
                    daftar kerja ini.
                </p>
            </div>
        </AppLayout>
    );
}
