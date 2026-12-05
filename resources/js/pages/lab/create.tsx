import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Parameter {
    id: number;
    code: string;
    name: string;
    method: string | null;
    result_type: 'select' | 'number' | 'text';
    options: Record<string, string> | null;
    pass_values: string[] | null;
    unit: string | null;
    required_for_release: boolean;
    sop_reference: string | null;
}

interface Props {
    unit: { id: number; bag_number: string; collected_at: string; declared_group: string | null; lab_status: string };
    parameters: Parameter[];
    abo: string[];
    rh: Record<string, string>;
}

type ResultInput = { result: string; reagent_lot: string; notes: string };

export default function LabCreate({ unit, parameters, abo, rh }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Laboratorium', href: '/lab' },
        { title: unit.bag_number, href: `/lab/units/${unit.id}/tests/create` },
    ];

    const { data, setData, post, processing, errors } = useForm({
        abo: '',
        rh: '',
        notes: '',
        results: Object.fromEntries(parameters.map((parameter) => [parameter.id, { result: '', reagent_lot: '', notes: '' }])) as Record<
            number,
            ResultInput
        >,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];
    const setResult = (id: number, field: keyof ResultInput, value: string) =>
        setData('results', { ...data.results, [id]: { ...data.results[id], [field]: value } });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('lab.tests.store', unit.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Hasil Lab ${unit.bag_number}`} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Input Hasil Laboratorium — ${unit.bag_number}`}
                    description={`Diambil ${formatDateTime(unit.collected_at)}. Golongan menurut pengakuan pendonor: ${unit.declared_group ?? 'tidak diketahui'}.`}
                />

                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Konfirmasi golongan darah</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>ABO *</Label>
                            <div className="flex gap-2">
                                {abo.map((group) => (
                                    <Button
                                        key={group}
                                        type="button"
                                        variant={data.abo === group ? 'default' : 'outline'}
                                        className="flex-1 text-base font-bold"
                                        onClick={() => setData('abo', group)}
                                    >
                                        {group}
                                    </Button>
                                ))}
                            </div>
                            <InputError message={errors.abo} />
                        </div>
                        <div className="grid gap-2">
                            <Label>Rhesus *</Label>
                            <div className="flex gap-2">
                                {Object.entries(rh).map(([value, label]) => (
                                    <Button
                                        key={value}
                                        type="button"
                                        variant={data.rh === value ? 'default' : 'outline'}
                                        className="flex-1"
                                        onClick={() => setData('rh', value)}
                                    >
                                        {value === 'POS' ? 'Positif' : 'Negatif'} ({label})
                                    </Button>
                                ))}
                            </div>
                            <InputError message={errors.rh} />
                        </div>
                    </div>
                </section>

                <section className="grid gap-2 rounded-xl border p-5">
                    <h2 className="font-semibold">Uji saring & parameter lain</h2>
                    {parameters.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            Belum ada parameter laboratorium. Atur di Pengaturan → Parameter Laboratorium sesuai SOP.
                        </p>
                    ) : (
                        <div className="divide-y">
                            {parameters.map((parameter) => {
                                const input = data.results[parameter.id];
                                const failing =
                                    parameter.result_type === 'select' &&
                                    input.result !== '' &&
                                    !(parameter.pass_values ?? []).includes(input.result);

                                return (
                                    <div
                                        key={parameter.id}
                                        className={cn(
                                            'grid gap-3 py-3 md:grid-cols-[1fr_220px_160px]',
                                            failing && '-mx-2 rounded-lg bg-red-50/70 px-2 dark:bg-red-950/30',
                                        )}
                                    >
                                        <div>
                                            <p className="text-sm font-medium">
                                                {parameter.name}
                                                {parameter.required_for_release && <span className="text-destructive"> *</span>}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {[parameter.code, parameter.method, parameter.sop_reference].filter(Boolean).join(' · ')}
                                                {!parameter.required_for_release && ' · informasi'}
                                            </p>
                                            {failing && <StatusBadge label="Tidak memenuhi syarat rilis" tone="danger" className="mt-1" />}
                                            <InputError message={errorFor(`results.${parameter.id}.result`)} />
                                        </div>
                                        {parameter.result_type === 'select' ? (
                                            <NativeSelect
                                                value={input.result}
                                                onChange={(e) => setResult(parameter.id, 'result', e.target.value)}
                                                aria-label={`Hasil ${parameter.name}`}
                                            >
                                                <option value="">Pilih hasil…</option>
                                                {Object.entries(parameter.options ?? {}).map(([value, label]) => (
                                                    <option key={value} value={value}>
                                                        {label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        ) : (
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    type={parameter.result_type === 'number' ? 'number' : 'text'}
                                                    step="any"
                                                    value={input.result}
                                                    onChange={(e) => setResult(parameter.id, 'result', e.target.value)}
                                                    aria-label={`Hasil ${parameter.name}`}
                                                />
                                                {parameter.unit && <span className="text-muted-foreground text-sm">{parameter.unit}</span>}
                                            </div>
                                        )}
                                        <Input
                                            value={input.reagent_lot}
                                            onChange={(e) => setResult(parameter.id, 'reagent_lot', e.target.value)}
                                            placeholder="Lot reagen"
                                            aria-label={`Lot reagen ${parameter.name}`}
                                        />
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                <div className="grid gap-2">
                    <Label htmlFor="notes">Catatan</Label>
                    <Input id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </div>
                <InputError message={errorFor('unit')} />

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" asChild>
                        <Link href={route('lab.index')}>Batal</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan & Ajukan Validasi
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
