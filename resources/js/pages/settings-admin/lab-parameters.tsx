import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import EmptyState from '@/components/shared/empty-state';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FlaskConical, LoaderCircle, Pencil, Plus, Trash2, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Parameter {
    id: number;
    code: string;
    name: string;
    method: string | null;
    result_type: string;
    options: Record<string, string> | null;
    pass_values: string[] | null;
    pass_min: number | null;
    pass_max: number | null;
    unit: string | null;
    required_for_release: boolean;
    sop_reference: string | null;
    sort_order: number;
    is_active: boolean;
}

interface Props {
    parameters: Parameter[];
    resultTypes: Record<string, string>;
    can: { create: boolean; update: boolean; delete: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Parameter Laboratorium', href: '/settings/lab-parameters' }];

function passText(parameter: Parameter): string {
    if (parameter.result_type === 'select') {
        return (parameter.pass_values ?? []).map((value) => parameter.options?.[value] ?? value).join(', ') || '—';
    }

    if (parameter.result_type === 'number') {
        return `${parameter.pass_min ?? '…'} s.d. ${parameter.pass_max ?? '…'}${parameter.unit ? ` ${parameter.unit}` : ''}`;
    }

    return 'Tidak dinilai';
}

export default function LabParameters({ parameters, resultTypes, can }: Props) {
    const [editing, setEditing] = useState<Parameter | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Parameter | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Parameter Laboratorium" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Parameter Laboratorium"
                    description="Uji saring dan pemeriksaan lain beserta hasil yang memenuhi syarat rilis, sesuai SOP dan ketentuan yang berlaku."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Tambah Parameter
                            </Button>
                        )
                    }
                />
                <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    Sistem tidak menyediakan parameter bawaan. Produk hanya dapat dirilis bila semua parameter bertanda "wajib rilis" memenuhi syarat.
                    Konfirmasi golongan ABO/Rh selalu diminta pada setiap pemeriksaan.
                </p>
                {parameters.length === 0 ? (
                    <EmptyState icon={FlaskConical} title="Belum ada parameter" description="Tambahkan parameter uji saring sesuai SOP." />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Parameter</th>
                                    <th className="px-4 py-3 font-medium">Jenis hasil</th>
                                    <th className="px-4 py-3 font-medium">Memenuhi syarat</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {parameters.map((parameter) => (
                                    <tr key={parameter.id}>
                                        <td className="px-4 py-3">
                                            <span className="font-medium">{parameter.name}</span>
                                            <span className="text-muted-foreground block text-xs">
                                                {[parameter.code, parameter.method, parameter.sop_reference].filter(Boolean).join(' · ')}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">{resultTypes[parameter.result_type]}</td>
                                        <td className="px-4 py-3">{passText(parameter)}</td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                {parameter.required_for_release ? (
                                                    <StatusBadge label="Wajib rilis" tone="info" />
                                                ) : (
                                                    <StatusBadge label="Informasi" />
                                                )}
                                                {!parameter.is_active && <StatusBadge label="Nonaktif" />}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {can.update && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    onClick={() => setEditing(parameter)}
                                                    aria-label={`Ubah ${parameter.code}`}
                                                >
                                                    <Pencil />
                                                </Button>
                                            )}
                                            {can.delete && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-destructive"
                                                    onClick={() => setDeleting(parameter)}
                                                    aria-label={`Hapus ${parameter.code}`}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
            {editing !== null && (
                <ParameterDialog parameter={editing === 'new' ? null : editing} resultTypes={resultTypes} onClose={() => setEditing(null)} />
            )}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus parameter ${deleting?.code}?`}
                description="Parameter tidak dipakai pada pemeriksaan baru. Hasil lama tetap menyimpan definisinya."
                confirmLabel="Hapus"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.lab-parameters.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })
                }
            />
        </AppLayout>
    );
}

function ParameterDialog({
    parameter,
    resultTypes,
    onClose,
}: {
    parameter: Parameter | null;
    resultTypes: Record<string, string>;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors, transform } = useForm({
        code: parameter?.code ?? '',
        name: parameter?.name ?? '',
        method: parameter?.method ?? '',
        result_type: parameter?.result_type ?? 'select',
        options: Object.entries(parameter?.options ?? {}).map(([value, label]) => ({ value, label })),
        pass_values: parameter?.pass_values ?? ([] as string[]),
        pass_min: parameter?.pass_min?.toString() ?? '',
        pass_max: parameter?.pass_max?.toString() ?? '',
        unit: parameter?.unit ?? '',
        required_for_release: (parameter?.required_for_release ?? true) as boolean,
        sop_reference: parameter?.sop_reference ?? '',
        sort_order: String(parameter?.sort_order ?? 0),
        is_active: (parameter?.is_active ?? true) as boolean,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            ...values,
            options: values.result_type === 'select' ? values.options : null,
            pass_values: values.result_type === 'select' ? values.pass_values : null,
            pass_min: values.pass_min === '' ? null : values.pass_min,
            pass_max: values.pass_max === '' ? null : values.pass_max,
        }));
        const options = { preserveScroll: true, onSuccess: onClose };

        if (parameter) {
            put(route('settings.lab-parameters.update', parameter.id), options);
        } else {
            post(route('settings.lab-parameters.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{parameter ? 'Ubah Parameter' : 'Tambah Parameter'}</DialogTitle>
                        <DialogDescription>Isi sesuai SOP laboratorium dan cantumkan rujukannya.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-[160px_1fr]">
                        <div className="grid gap-2">
                            <Label htmlFor="p-code">Kode</Label>
                            <Input id="p-code" value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} />
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="p-name">Nama pemeriksaan</Label>
                            <Input id="p-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                            <InputError message={errors.name} />
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="p-method">Metode</Label>
                            <Input id="p-method" value={data.method} onChange={(e) => setData('method', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="p-sop">Rujukan SOP</Label>
                            <Input id="p-sop" value={data.sop_reference} onChange={(e) => setData('sop_reference', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="p-order">Urutan</Label>
                            <Input
                                id="p-order"
                                type="number"
                                min={0}
                                value={data.sort_order}
                                onChange={(e) => setData('sort_order', e.target.value)}
                            />
                        </div>
                    </div>
                    <div className="grid gap-2 sm:max-w-sm">
                        <Label htmlFor="p-type">Jenis hasil</Label>
                        <NativeSelect id="p-type" value={data.result_type} onChange={(e) => setData('result_type', e.target.value)}>
                            {Object.entries(resultTypes).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {data.result_type === 'select' && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">Pilihan hasil — centang yang memenuhi syarat rilis</legend>
                            {data.options.map((option, index) => (
                                <div key={index} className="flex items-center gap-2">
                                    <Checkbox
                                        checked={option.value !== '' && data.pass_values.includes(option.value)}
                                        disabled={option.value === ''}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'pass_values',
                                                checked === true
                                                    ? [...data.pass_values, option.value]
                                                    : data.pass_values.filter((value) => value !== option.value),
                                            )
                                        }
                                        aria-label="Memenuhi syarat"
                                    />
                                    <Input
                                        value={option.value}
                                        onChange={(e) =>
                                            setData(
                                                'options',
                                                data.options.map((row, i) => (i === index ? { ...row, value: e.target.value.toLowerCase() } : row)),
                                            )
                                        }
                                        placeholder="kode, mis. nr"
                                        className="w-32 font-mono"
                                    />
                                    <Input
                                        value={option.label}
                                        onChange={(e) =>
                                            setData(
                                                'options',
                                                data.options.map((row, i) => (i === index ? { ...row, label: e.target.value } : row)),
                                            )
                                        }
                                        placeholder="Label, mis. Non-reaktif"
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        onClick={() =>
                                            setData(
                                                'options',
                                                data.options.filter((_, i) => i !== index),
                                            )
                                        }
                                        aria-label="Hapus pilihan"
                                    >
                                        <X />
                                    </Button>
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-fit"
                                onClick={() => setData('options', [...data.options, { value: '', label: '' }])}
                            >
                                <Plus /> Pilihan
                            </Button>
                            <InputError message={errors.options ?? errorFor('options.0.value') ?? errors.pass_values} />
                        </fieldset>
                    )}
                    {data.result_type === 'number' && (
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="p-min">Memenuhi bila ≥</Label>
                                <Input
                                    id="p-min"
                                    type="number"
                                    step="any"
                                    value={data.pass_min}
                                    onChange={(e) => setData('pass_min', e.target.value)}
                                />
                                <InputError message={errors.pass_min} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="p-max">dan ≤</Label>
                                <Input
                                    id="p-max"
                                    type="number"
                                    step="any"
                                    value={data.pass_max}
                                    onChange={(e) => setData('pass_max', e.target.value)}
                                />
                                <InputError message={errors.pass_max} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="p-unit">Satuan</Label>
                                <Input id="p-unit" value={data.unit} onChange={(e) => setData('unit', e.target.value)} />
                            </div>
                        </div>
                    )}
                    <div className="flex flex-wrap gap-6 text-sm">
                        <label className="flex items-center gap-2">
                            <Checkbox
                                checked={data.required_for_release}
                                onCheckedChange={(checked) => setData('required_for_release', checked === true)}
                            />{' '}
                            Wajib memenuhi syarat sebelum rilis
                        </label>
                        <label className="flex items-center gap-2">
                            <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} /> Aktif
                        </label>
                    </div>
                    <InputError message={errors.required_for_release} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
