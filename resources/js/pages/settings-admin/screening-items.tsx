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
import { ClipboardList, LoaderCircle, Pencil, Plus, Trash2, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Item {
    id: number;
    code: string;
    section: string;
    label: string;
    help_text: string | null;
    answer_type: string;
    options: Record<string, string> | null;
    unit: string | null;
    attention_answer: string | null;
    attention_below: number | null;
    attention_above: number | null;
    sop_reference: string | null;
    is_required: boolean;
    sort_order: number;
    is_active: boolean;
}

interface Props {
    items: Item[];
    sections: Record<string, string>;
    answerTypes: Record<string, string>;
    can: { create: boolean; update: boolean; delete: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Skrining', href: '/settings/screening-items' }];

function attentionText(item: Item): string | null {
    if (item.answer_type === 'yes_no' && item.attention_answer) {
        return `Jawaban "${item.attention_answer === 'yes' ? 'Ya' : 'Tidak'}"`;
    }

    if (item.answer_type === 'select' && item.attention_answer) {
        return `Pilihan "${item.options?.[item.attention_answer] ?? item.attention_answer}"`;
    }

    if (item.answer_type === 'number' && (item.attention_below !== null || item.attention_above !== null)) {
        return (
            [item.attention_below !== null && `< ${item.attention_below}`, item.attention_above !== null && `> ${item.attention_above}`]
                .filter(Boolean)
                .join(' atau ') + (item.unit ? ` ${item.unit}` : '')
        );
    }

    return null;
}

export default function ScreeningItems({ items, sections, answerTypes, can }: Props) {
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Item | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Skrining" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Skrining"
                    description="Pertanyaan anamnesis dan item pemeriksaan fisik sesuai SOP UDD. Ambang 'perlu perhatian' hanya penanda bagi petugas — sistem tidak menetapkan kelayakan."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Tambah Item
                            </Button>
                        )
                    }
                />
                <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    Sistem tidak menyediakan pertanyaan atau nilai ambang bawaan. Isi berdasarkan SOP resmi yang berlaku dan cantumkan rujukannya.
                    Perubahan tidak mengubah riwayat skrining yang sudah tersimpan.
                </p>

                {items.length === 0 ? (
                    <EmptyState
                        icon={ClipboardList}
                        title="Belum ada item skrining"
                        description="Tambahkan pertanyaan anamnesis dan pemeriksaan sesuai SOP."
                    />
                ) : (
                    Object.entries(sections).map(([section, title]) => {
                        const rows = items.filter((item) => item.section === section);

                        return rows.length === 0 ? null : (
                            <section key={section} className="overflow-hidden rounded-xl border">
                                <h2 className="bg-muted/50 px-4 py-2 text-sm font-semibold">{title}</h2>
                                <ul className="divide-y">
                                    {rows.map((item) => (
                                        <li key={item.id} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                                            <div className="grid gap-1">
                                                <span className="text-sm font-medium">
                                                    {item.label}
                                                    {item.is_required && <span className="text-destructive"> *</span>}
                                                </span>
                                                <span className="text-muted-foreground text-xs">
                                                    <span className="font-mono">{item.code}</span> · {answerTypes[item.answer_type]}
                                                    {item.unit && ` (${item.unit})`}
                                                    {item.sop_reference && ` · ${item.sop_reference}`}
                                                </span>
                                                <div className="flex flex-wrap gap-1">
                                                    {attentionText(item) && (
                                                        <StatusBadge label={`Perlu perhatian: ${attentionText(item)}`} tone="warning" />
                                                    )}
                                                    {!item.is_active && <StatusBadge label="Nonaktif" />}
                                                </div>
                                            </div>
                                            <div className="flex gap-1">
                                                {can.update && (
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => setEditing(item)}
                                                        aria-label={`Ubah ${item.code}`}
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                )}
                                                {can.delete && (
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="text-destructive"
                                                        onClick={() => setDeleting(item)}
                                                        aria-label={`Hapus ${item.code}`}
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        );
                    })
                )}
            </div>

            {editing !== null && (
                <ItemDialog
                    item={editing === 'new' ? null : editing}
                    sections={sections}
                    answerTypes={answerTypes}
                    onClose={() => setEditing(null)}
                />
            )}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus item ${deleting?.code}?`}
                description="Item tidak lagi muncul pada skrining baru. Riwayat skrining lama tetap menyimpan pertanyaan ini. Pertimbangkan menonaktifkan saja."
                confirmLabel="Hapus"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.screening-items.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })
                }
            />
        </AppLayout>
    );
}

function ItemDialog({
    item,
    sections,
    answerTypes,
    onClose,
}: {
    item: Item | null;
    sections: Record<string, string>;
    answerTypes: Record<string, string>;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors, transform } = useForm({
        code: item?.code ?? '',
        section: item?.section ?? 'anamnesis',
        label: item?.label ?? '',
        help_text: item?.help_text ?? '',
        answer_type: item?.answer_type ?? 'yes_no',
        options: Object.entries(item?.options ?? {}).map(([value, label]) => ({ value, label })),
        unit: item?.unit ?? '',
        attention_answer: item?.attention_answer ?? '',
        attention_below: item?.attention_below?.toString() ?? '',
        attention_above: item?.attention_above?.toString() ?? '',
        sop_reference: item?.sop_reference ?? '',
        is_required: item?.is_required ?? true,
        sort_order: String(item?.sort_order ?? 0),
        is_active: item?.is_active ?? true,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            ...values,
            options: values.answer_type === 'select' ? values.options : null,
            attention_answer: values.attention_answer || null,
            attention_below: values.attention_below === '' ? null : values.attention_below,
            attention_above: values.attention_above === '' ? null : values.attention_above,
        }));
        const options = { preserveScroll: true, onSuccess: onClose };

        if (item) {
            put(route('settings.screening-items.update', item.id), options);
        } else {
            post(route('settings.screening-items.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{item ? 'Ubah Item Skrining' : 'Tambah Item Skrining'}</DialogTitle>
                        <DialogDescription>Gunakan redaksi dan ambang sesuai SOP resmi.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-[160px_1fr_120px]">
                        <div className="grid gap-2">
                            <Label htmlFor="item-code">Kode</Label>
                            <Input id="item-code" value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} />
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="item-section">Bagian</Label>
                            <NativeSelect id="item-section" value={data.section} onChange={(e) => setData('section', e.target.value)}>
                                {Object.entries(sections).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="item-order">Urutan</Label>
                            <Input
                                id="item-order"
                                type="number"
                                min={0}
                                value={data.sort_order}
                                onChange={(e) => setData('sort_order', e.target.value)}
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="item-label">Pertanyaan / item pemeriksaan</Label>
                        <Input id="item-label" value={data.label} onChange={(e) => setData('label', e.target.value)} />
                        <InputError message={errors.label} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="item-help">Petunjuk (opsional)</Label>
                            <Input id="item-help" value={data.help_text} onChange={(e) => setData('help_text', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="item-sop">Rujukan SOP</Label>
                            <Input
                                id="item-sop"
                                value={data.sop_reference}
                                onChange={(e) => setData('sop_reference', e.target.value)}
                                placeholder="mis. SOP-UDD/PD/03 butir 4"
                            />
                        </div>
                    </div>
                    <div className="grid gap-2 sm:max-w-xs">
                        <Label htmlFor="item-type">Jenis jawaban</Label>
                        <NativeSelect
                            id="item-type"
                            value={data.answer_type}
                            onChange={(e) => setData((current) => ({ ...current, answer_type: e.target.value, attention_answer: '' }))}
                        >
                            {Object.entries(answerTypes).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    {data.answer_type === 'select' && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">Pilihan jawaban</legend>
                            {data.options.map((option, index) => (
                                <div key={index} className="flex gap-2">
                                    <Input
                                        value={option.value}
                                        onChange={(e) =>
                                            setData(
                                                'options',
                                                data.options.map((row, i) => (i === index ? { ...row, value: e.target.value.toLowerCase() } : row)),
                                            )
                                        }
                                        placeholder="kode"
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
                                        placeholder="Label"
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
                            <InputError message={errors.options ?? errorFor('options.0.value')} />
                        </fieldset>
                    )}

                    <fieldset className="grid gap-3 rounded-lg border p-4">
                        <legend className="px-1 text-sm font-medium">Penanda "perlu perhatian" (opsional, sesuai SOP)</legend>
                        {data.answer_type === 'yes_no' && (
                            <NativeSelect
                                value={data.attention_answer}
                                onChange={(e) => setData('attention_answer', e.target.value)}
                                aria-label="Jawaban perlu perhatian"
                            >
                                <option value="">Tidak ada</option>
                                <option value="yes">Bila dijawab "Ya"</option>
                                <option value="no">Bila dijawab "Tidak"</option>
                            </NativeSelect>
                        )}
                        {data.answer_type === 'select' && (
                            <NativeSelect
                                value={data.attention_answer}
                                onChange={(e) => setData('attention_answer', e.target.value)}
                                aria-label="Pilihan perlu perhatian"
                            >
                                <option value="">Tidak ada</option>
                                {data.options
                                    .filter((option) => option.value)
                                    .map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label || option.value}
                                        </option>
                                    ))}
                            </NativeSelect>
                        )}
                        {data.answer_type === 'number' && (
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="grid gap-1">
                                    <Label htmlFor="item-unit">Satuan</Label>
                                    <Input id="item-unit" value={data.unit} onChange={(e) => setData('unit', e.target.value)} />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="item-below">Bila kurang dari</Label>
                                    <Input
                                        id="item-below"
                                        type="number"
                                        step="any"
                                        value={data.attention_below}
                                        onChange={(e) => setData('attention_below', e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="item-above">Bila lebih dari</Label>
                                    <Input
                                        id="item-above"
                                        type="number"
                                        step="any"
                                        value={data.attention_above}
                                        onChange={(e) => setData('attention_above', e.target.value)}
                                    />
                                    <InputError message={errors.attention_above} />
                                </div>
                            </div>
                        )}
                        {data.answer_type === 'text' && <p className="text-muted-foreground text-sm">Jawaban teks tidak diberi penanda otomatis.</p>}
                        <InputError message={errors.attention_answer} />
                    </fieldset>

                    <div className="flex flex-wrap gap-6 text-sm">
                        <label className="flex items-center gap-2">
                            <Checkbox checked={data.is_required} onCheckedChange={(checked) => setData('is_required', checked === true)} /> Wajib
                            dijawab
                        </label>
                        <label className="flex items-center gap-2">
                            <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} /> Aktif
                        </label>
                    </div>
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
