import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import { type FormEvent } from 'react';

interface MetricOption {
    key: string;
    label: string;
    group_label: string;
    unit: string;
    comparison_mode: string;
    formula: string;
    scopes: string[];
}

interface Props {
    target: {
        id: number;
        target_period_id: number;
        metric_key: string;
        title: string;
        unit: string;
        comparison_mode: string;
        target_value: number;
        scope_blood_group: string;
        scope_rhesus: string;
        scope_location: string;
        scope_work_unit_id: string;
        scope_category_id: string;
        definition_note: string;
    } | null;
    periods: Array<{ id: number; code: string; name: string; period_type: string }>;
    metrics: MetricOption[];
    comparisonModes: Record<string, string>;
    bloodGroups: string[];
    workUnits: Array<{ id: number; name: string }>;
    activityCategories: Array<{ id: number; name: string }>;
}

export default function TargetForm({ target, periods, metrics, comparisonModes, bloodGroups, workUnits, activityCategories }: Props) {
    const isEdit = target !== null;
    const defaultMetric = metrics[0];

    const form = useForm({
        target_period_id: target ? String(target.target_period_id) : String(periods[0]?.id ?? ''),
        metric_key: target?.metric_key ?? defaultMetric?.key ?? 'donor_total',
        title: target?.title ?? defaultMetric?.label ?? '',
        unit: target?.unit ?? defaultMetric?.unit ?? 'pendonor',
        comparison_mode: target?.comparison_mode ?? defaultMetric?.comparison_mode ?? 'at_least',
        target_value: target ? String(target.target_value) : '',
        scope_blood_group: target?.scope_blood_group ?? '',
        scope_rhesus: target?.scope_rhesus ?? '',
        scope_location: target?.scope_location ?? '',
        scope_work_unit_id: target?.scope_work_unit_id ?? '',
        scope_category_id: target?.scope_category_id ?? '',
        definition_note: target?.definition_note ?? '',
    });

    const selectedMetric = metrics.find((m) => m.key === form.data.metric_key);

    const onMetricChange = (key: string) => {
        const next = metrics.find((m) => m.key === key);
        form.setData((prev) => ({
            ...prev,
            metric_key: key,
            title: isEdit ? prev.title : (next?.label ?? prev.title),
            unit: next?.unit ?? prev.unit,
            comparison_mode: next?.comparison_mode ?? prev.comparison_mode,
        }));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (isEdit && target) {
            form.put(route('targets.update', target.id));
        } else {
            form.post(route('targets.store'));
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Target & Pencapaian', href: '/targets' },
        { title: isEdit ? 'Ubah Target' : 'Tambah Target', href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Ubah Target' : 'Tambah Target'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={isEdit ? 'Ubah Target' : 'Tambah Target Baru'}
                    description="Pilih periode dan indikator baku agar perhitungan capaian konsisten dan tidak dihitung ganda."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('targets.index')}>
                                <ArrowLeft /> Kembali
                            </Link>
                        </Button>
                    }
                />

                <form onSubmit={submit} className="grid max-w-3xl gap-5 rounded-xl border p-5">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="target_period_id">Periode Target</Label>
                            <NativeSelect
                                id="target_period_id"
                                value={form.data.target_period_id}
                                disabled={isEdit}
                                onChange={(e) => form.setData('target_period_id', e.target.value)}
                            >
                                <option value="">Pilih periode…</option>
                                {periods.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            {form.errors.target_period_id && <p className="text-destructive text-xs">{form.errors.target_period_id}</p>}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="metric_key">Indikator</Label>
                            <NativeSelect
                                id="metric_key"
                                value={form.data.metric_key}
                                disabled={isEdit}
                                onChange={(e) => onMetricChange(e.target.value)}
                            >
                                {metrics.map((m) => (
                                    <option key={m.key} value={m.key}>
                                        [{m.group_label}] {m.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            {form.errors.metric_key && <p className="text-destructive text-xs">{form.errors.metric_key}</p>}
                        </div>
                    </div>

                    {selectedMetric && (
                        <div className="bg-muted/40 rounded-lg border p-3 text-xs">
                            <span className="font-semibold">Rumus Baku:</span> {selectedMetric.formula}
                        </div>
                    )}

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="title">Judul Target</Label>
                            <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                            {form.errors.title && <p className="text-destructive text-xs">{form.errors.title}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="target_value">Nilai Target</Label>
                                <Input
                                    id="target_value"
                                    type="number"
                                    step="0.01"
                                    value={form.data.target_value}
                                    onChange={(e) => form.setData('target_value', e.target.value)}
                                    required
                                />
                                {form.errors.target_value && <p className="text-destructive text-xs">{form.errors.target_value}</p>}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit">Satuan</Label>
                                <Input id="unit" value={form.data.unit} onChange={(e) => form.setData('unit', e.target.value)} required />
                            </div>
                        </div>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="comparison_mode">Mode Evaluasi</Label>
                        <NativeSelect
                            id="comparison_mode"
                            value={form.data.comparison_mode}
                            onChange={(e) => form.setData('comparison_mode', e.target.value)}
                        >
                            {Object.entries(comparisonModes).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    {selectedMetric?.scopes.includes('blood_group') && (
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="scope_blood_group">Golongan Darah</Label>
                                <NativeSelect
                                    id="scope_blood_group"
                                    value={form.data.scope_blood_group}
                                    onChange={(e) => form.setData('scope_blood_group', e.target.value)}
                                >
                                    <option value="">Semua golongan</option>
                                    {bloodGroups.map((bg) => (
                                        <option key={bg} value={bg}>
                                            {bg}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="scope_rhesus">Rhesus (opsional)</Label>
                                <NativeSelect
                                    id="scope_rhesus"
                                    value={form.data.scope_rhesus}
                                    onChange={(e) => form.setData('scope_rhesus', e.target.value)}
                                >
                                    <option value="">Semua rhesus</option>
                                    <option value="POS">Positif (+)</option>
                                    <option value="NEG">Negatif (−)</option>
                                </NativeSelect>
                            </div>
                        </div>
                    )}

                    {selectedMetric?.scopes.includes('location') && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="scope_location">Lokasi / Jenis Lokasi Pengambilan</Label>
                            <Input
                                id="scope_location"
                                value={form.data.scope_location}
                                onChange={(e) => form.setData('scope_location', e.target.value)}
                                placeholder="Contoh: Mobil Unit atau Kantor UDD"
                            />
                        </div>
                    )}

                    {selectedMetric?.scopes.includes('work_unit') && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="scope_work_unit_id">Unit Kerja (opsional)</Label>
                            <NativeSelect
                                id="scope_work_unit_id"
                                value={form.data.scope_work_unit_id}
                                onChange={(e) => form.setData('scope_work_unit_id', e.target.value)}
                            >
                                <option value="">Semua unit kerja</option>
                                {workUnits.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}

                    {selectedMetric?.scopes.includes('category') && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="scope_category_id">Kategori Kegiatan (opsional)</Label>
                            <NativeSelect
                                id="scope_category_id"
                                value={form.data.scope_category_id}
                                onChange={(e) => form.setData('scope_category_id', e.target.value)}
                            >
                                <option value="">Semua kategori kegiatan</option>
                                {activityCategories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}

                    <div className="grid gap-1.5">
                        <Label htmlFor="definition_note">Catatan Definisi / SOP Rujukan (opsional)</Label>
                        <Textarea
                            id="definition_note"
                            value={form.data.definition_note}
                            onChange={(e) => form.setData('definition_note', e.target.value)}
                            rows={3}
                        />
                    </div>

                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" asChild>
                            <Link href={route('targets.index')}>Batal</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            <Save /> Simpan Target
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
