import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { type FormEvent } from 'react';

interface PeriodRow extends Record<string, unknown> {
    id: number;
    code: string;
    name: string;
    period_type: string;
    period_type_label: string;
    starts_on: string;
    ends_on: string;
    status: string;
    status_label: string;
    targets_count: number;
    activities_count: number;
    notes: string | null;
}

interface Props {
    periods: Paginated<PeriodRow>;
    filters: TableQuery & { period_type?: string | null };
    weekStartsOn: number;
    weekDays: Record<string, string>;
    periodTypes: Record<string, string>;
    timezone: string;
    can: { create: boolean; update: boolean; configureWeek: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Target & Pencapaian', href: '/targets' },
    { title: 'Periode Target', href: '/targets/periods' },
];

export default function TargetPeriods({ periods, filters, weekStartsOn, weekDays, periodTypes, timezone, can }: Props) {
    const form = useForm({
        period_type: 'monthly',
        reference_date: new Date().toISOString().slice(0, 10),
        starts_on: '',
        ends_on: '',
        code: '',
        name: '',
        notes: '',
    });

    const weekForm = useForm({
        week_starts_on: String(weekStartsOn),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('targets.periods.store'), {
            onSuccess: () => form.reset('starts_on', 'ends_on', 'code', 'name', 'notes'),
        });
    };

    const columns: DataTableColumn<PeriodRow>[] = [
        { key: 'code', header: 'Kode', sortable: true, cell: (row) => <span className="font-mono text-xs">{row.code}</span> },
        {
            key: 'name',
            header: 'Nama Periode',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <Link href={`${route('targets.index')}?period_id=${row.id}`} className="text-primary font-medium hover:underline">
                        {row.name}
                    </Link>
                    <span className="text-muted-foreground text-xs">{row.period_type_label}</span>
                </div>
            ),
        },
        {
            key: 'starts_on',
            header: 'Rentang Tanggal',
            sortable: true,
            cell: (row) => `${formatDate(row.starts_on)} – ${formatDate(row.ends_on)}`,
        },
        {
            key: 'targets_count',
            header: 'Target / Kegiatan',
            cell: (row) => `${formatNumber(row.targets_count)} target · ${formatNumber(row.activities_count)} kegiatan`,
        },
        {
            key: 'status',
            header: 'Status',
            sortable: true,
            cell: (row) => <StatusBadge label={row.status_label} tone={row.status === 'open' ? 'success' : 'neutral'} />,
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) =>
                can.update ? (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => router.post(route('targets.periods.status', row.id), { status: row.status === 'open' ? 'closed' : 'open' })}
                    >
                        {row.status === 'open' ? 'Tutup' : 'Buka kembali'}
                    </Button>
                ) : null,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Periode Target" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Periode Target Mingguan & Bulanan"
                    description={`Periode mingguan mengikuti awal minggu (${weekDays[String(weekStartsOn)] ?? 'Senin'}) dan zona waktu ${timezone}.`}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('targets.index')}>
                                <ArrowLeft /> Kembali ke Dashboard Target
                            </Link>
                        </Button>
                    }
                />

                {can.configureWeek && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            weekForm.put(route('targets.periods.week-start'));
                        }}
                        className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="week_starts_on">Konfigurasi awal minggu</Label>
                            <NativeSelect
                                id="week_starts_on"
                                value={weekForm.data.week_starts_on}
                                onChange={(e) => weekForm.setData('week_starts_on', e.target.value)}
                                className="w-44"
                            >
                                {Object.entries(weekDays).map(([val, label]) => (
                                    <option key={val} value={val}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <Button type="submit" variant="outline" disabled={weekForm.processing}>
                            Simpan Awal Minggu
                        </Button>
                    </form>
                )}

                {can.create && (
                    <form onSubmit={submit} className="grid gap-4 rounded-xl border p-4">
                        <h2 className="text-sm font-semibold">Buat Periode Baru</h2>
                        <div className="grid gap-3 md:grid-cols-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="period_type">Jenis Periode</Label>
                                <NativeSelect
                                    id="period_type"
                                    value={form.data.period_type}
                                    onChange={(e) => form.setData('period_type', e.target.value)}
                                >
                                    {Object.entries(periodTypes).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="reference_date">Tanggal Acuan (otomatis hitung rentang)</Label>
                                <Input
                                    id="reference_date"
                                    type="date"
                                    value={form.data.reference_date}
                                    onChange={(e) => form.setData('reference_date', e.target.value)}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="period_name">Nama (opsional)</Label>
                                <Input
                                    id="period_name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="Otomatis dari tanggal acuan"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="period_code">Kode (opsional)</Label>
                                <Input
                                    id="period_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="Contoh: 2026-12"
                                />
                                {form.errors.code && <p className="text-destructive text-xs">{form.errors.code}</p>}
                            </div>
                        </div>
                        <div className="flex justify-end">
                            <Button type="submit" disabled={form.processing}>
                                <Plus /> Buat Periode
                            </Button>
                        </div>
                    </form>
                )}

                <DataTable columns={columns} data={periods} query={filters} emptyTitle="Belum ada periode target" />
            </div>
        </AppLayout>
    );
}
