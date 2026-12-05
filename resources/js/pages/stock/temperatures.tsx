import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Row extends Record<string, unknown> {
    id: number;
    location: string | null;
    range: string | null;
    temperature: number;
    out_of_range: boolean;
    action_taken: string | null;
    recorder: string | null;
    recorded_at: string;
}

interface Location {
    id: number;
    name: string;
    range: string | null;
    min: number | null;
    max: number | null;
}

interface Props {
    records: Paginated<Row>;
    locations: Location[];
    query: TableQuery;
    can: { create: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok Darah', href: '/stock' },
    { title: 'Suhu Penyimpanan', href: '/stock/temperatures' },
];

export default function Temperatures({ records, locations, query, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        storage_location_id: locations.length === 1 ? String(locations[0].id) : '',
        temperature: '',
        action_taken: '',
    });
    const location = locations.find((item) => String(item.id) === data.storage_location_id);
    const value = Number(data.temperature);
    const outOfRange =
        data.temperature !== '' &&
        location !== undefined &&
        ((location.min !== null && value < location.min) || (location.max !== null && value > location.max));

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('stock.temperatures.store'), { preserveScroll: true, onSuccess: () => reset('temperature', 'action_taken') });
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'recorded_at',
            header: 'Waktu',
            sortable: true,
            cell: (row) => <span className="text-sm whitespace-nowrap">{formatDateTime(row.recorded_at)}</span>,
        },
        { key: 'location', header: 'Lokasi', cell: (row) => <span className="text-sm">{row.location}</span> },
        {
            key: 'temperature',
            header: 'Suhu',
            cell: (row) => (
                <span className="flex items-center gap-2">
                    <span className="font-semibold tabular-nums">{row.temperature.toFixed(1)} °C</span>
                    {row.out_of_range && <StatusBadge label="Di luar rentang" tone="danger" />}
                </span>
            ),
        },
        { key: 'range', header: 'Rentang', cell: (row) => <span className="text-muted-foreground text-xs">{row.range ?? 'Belum diatur'}</span> },
        { key: 'action_taken', header: 'Tindakan', cell: (row) => <span className="text-sm">{row.action_taken ?? '—'}</span> },
        { key: 'recorder', header: 'Petugas', cell: (row) => <span className="text-sm">{row.recorder}</span> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Suhu Penyimpanan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pencatatan Suhu Penyimpanan"
                    description="Rentang suhu tiap lokasi diambil dari Master Data → Lokasi Penyimpanan (isi sesuai SOP). Integrasi sensor otomatis belum tersedia."
                />
                {can.create && (
                    <form onSubmit={submit} className="grid gap-3 rounded-xl border p-5 md:grid-cols-[1fr_140px_1.5fr_auto] md:items-end">
                        <div className="grid gap-1.5">
                            <Label htmlFor="t-loc">Lokasi</Label>
                            <NativeSelect
                                id="t-loc"
                                value={data.storage_location_id}
                                onChange={(e) => setData('storage_location_id', e.target.value)}
                            >
                                <option value="">Pilih…</option>
                                {locations.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                        {item.range && ` (${item.range})`}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.storage_location_id} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="t-temp">Suhu (°C)</Label>
                            <Input
                                id="t-temp"
                                type="number"
                                step="0.1"
                                inputMode="decimal"
                                value={data.temperature}
                                onChange={(e) => setData('temperature', e.target.value)}
                            />
                            <InputError message={errors.temperature} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="t-action">Tindakan {outOfRange && <span className="text-destructive">* (di luar rentang)</span>}</Label>
                            <Input
                                id="t-action"
                                value={data.action_taken}
                                onChange={(e) => setData('action_taken', e.target.value)}
                                placeholder={outOfRange ? 'mis. pindahkan kantong, hubungi teknisi' : 'Opsional'}
                            />
                            <InputError message={errors.action_taken} />
                        </div>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Catat
                        </Button>
                    </form>
                )}
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1.5 md:w-60">
                        <Label htmlFor="t-filter">Filter lokasi</Label>
                        <NativeSelect
                            id="t-filter"
                            value={String(query.storage_location_id ?? '')}
                            onChange={(e) =>
                                router.get(
                                    route('stock.temperatures.index'),
                                    { ...query, storage_location_id: e.target.value, page: 1 },
                                    { preserveState: true },
                                )
                            }
                        >
                            <option value="">Semua lokasi</option>
                            {locations.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button
                        variant={query.alerts ? 'default' : 'outline'}
                        onClick={() =>
                            router.get(
                                route('stock.temperatures.index'),
                                { ...query, alerts: query.alerts ? '' : 1, page: 1 },
                                { preserveState: true },
                            )
                        }
                    >
                        Hanya di luar rentang
                    </Button>
                </div>
                <DataTable columns={columns} data={records} query={query} emptyTitle="Belum ada catatan suhu" />
            </div>
        </AppLayout>
    );
}
