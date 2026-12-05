import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import FilterBar from '@/components/shared/filter-bar';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, LoaderCircle, Lock, Pencil, Plus, Settings2, Trash2, X } from 'lucide-react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface FieldDefinition {
    label: string;
    type: 'text' | 'number' | 'select';
    options?: Record<string, string>;
    option_labels?: Record<string, string>;
    manageable_options?: boolean;
    min?: number;
    max?: number;
    hint?: string;
}

interface Item extends Record<string, unknown> {
    id: number;
    code: string;
    name: string;
    description: string | null;
    attributes: Record<string, string | number> | null;
    sort_order: number;
    is_active: boolean;
    is_system: boolean;
}

interface Props {
    type: string;
    definition: { label: string; group: string; fields: Record<string, FieldDefinition> };
    types: Array<{ value: string; label: string; group: string }>;
    records: Paginated<Item>;
    query: TableQuery;
    can: { create: boolean; update: boolean; delete: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Master Data', href: '/settings/master-data' }];

export default function MasterData({ type, definition, types, records, query, can }: Props) {
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Item | null>(null);
    const groups = Array.from(new Set(types.map((item) => item.group)));
    const fieldEntries = Object.entries(definition.fields);

    const display = (field: FieldDefinition, value: string | number | undefined) => {
        if (value === undefined || value === null || value === '') {
            return <span className="text-muted-foreground">-</span>;
        }

        const labels = field.option_labels ?? field.options;

        return field.type === 'select' ? (labels?.[String(value)] ?? value) : value;
    };

    const columns: DataTableColumn<Item>[] = [
        { key: 'code', header: 'Kode', sortable: true, className: 'font-mono text-xs' },
        {
            key: 'name',
            header: 'Nama',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="flex items-center gap-1.5 font-medium">
                        {row.name}
                        {row.is_system && <Lock className="text-muted-foreground size-3" aria-label="Data baku sistem" />}
                    </span>
                    {row.description && <span className="text-muted-foreground text-xs">{row.description}</span>}
                </div>
            ),
        },
        ...fieldEntries.map(([key, field]) => ({
            key: `attr_${key}`,
            header: field.label,
            cell: (row: Item) => display(field, row.attributes?.[key]),
        })),
        {
            key: 'is_active',
            header: 'Status',
            cell: (row) => <StatusBadge label={row.is_active ? 'Aktif' : 'Nonaktif'} tone={row.is_active ? 'success' : 'neutral'} />,
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            cell: (row) => (
                <div className="flex justify-end gap-1">
                    {can.update && (
                        <Button size="icon" variant="ghost" onClick={() => setEditing(row)} aria-label={`Ubah ${row.name}`}>
                            <Pencil />
                        </Button>
                    )}
                    {can.delete && !row.is_system && (
                        <Button
                            size="icon"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() => setDeleting(row)}
                            aria-label={`Hapus ${row.name}`}
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Master Data — ${definition.label}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Master Data"
                    description="Data acuan yang dipakai seluruh modul. Data yang sudah dipakai sebaiknya dinonaktifkan, bukan dihapus."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Tambah {definition.label}
                            </Button>
                        )
                    }
                />

                <div className="grid gap-6 lg:grid-cols-[220px_1fr]">
                    <nav className="grid content-start gap-4" aria-label="Jenis master data">
                        {groups.map((group) => (
                            <div key={group} className="grid gap-1">
                                <p className="text-muted-foreground px-3 text-xs font-semibold tracking-wide uppercase">{group}</p>
                                {types
                                    .filter((item) => item.group === group)
                                    .map((item) => (
                                        <Link
                                            key={item.value}
                                            href={route('settings.master-data.index', item.value)}
                                            className={cn(
                                                'rounded-lg px-3 py-2 text-sm',
                                                item.value === type ? 'bg-primary/10 text-primary font-medium' : 'hover:bg-muted',
                                            )}
                                            aria-current={item.value === type ? 'page' : undefined}
                                        >
                                            {item.label}
                                        </Link>
                                    ))}
                            </div>
                        ))}
                    </nav>

                    <div className="grid content-start gap-4">
                        <FilterBar
                            search={String(query.search ?? '')}
                            searchPlaceholder={`Cari ${definition.label.toLowerCase()}…`}
                            onSearch={(search) =>
                                router.get(
                                    route('settings.master-data.index', type),
                                    { ...query, search, page: 1 },
                                    { preserveState: true, replace: true },
                                )
                            }
                            onReset={() => router.get(route('settings.master-data.index', type))}
                        />
                        {fieldEntries.some(([, field]) => field.hint === 'Sesuai SOP') && (
                            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                Parameter klinis (masa simpan, suhu) wajib diisi sesuai SOP resmi UDD. Sistem tidak menyediakan nilai bawaan.
                            </p>
                        )}
                        <DataTable columns={columns} data={records} query={query} emptyTitle={`Belum ada ${definition.label.toLowerCase()}`} />
                    </div>
                </div>
            </div>

            {editing !== null && (
                <ItemDialog
                    type={type}
                    definition={definition}
                    item={editing === 'new' ? null : editing}
                    can={can}
                    onClose={() => setEditing(null)}
                />
            )}

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus "${deleting?.name}"?`}
                description="Data diarsipkan dan tidak dapat dipilih lagi."
                confirmLabel="Hapus"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.master-data.destroy', [type, deleting.id]), {
                        preserveScroll: true,
                        onFinish: () => setDeleting(null),
                    })
                }
            />
        </AppLayout>
    );
}

function ItemDialog({
    type,
    definition,
    item,
    can,
    onClose,
}: {
    type: string;
    definition: Props['definition'];
    item: Item | null;
    can: Props['can'];
    onClose: () => void;
}) {
    const fieldEntries = Object.entries(definition.fields);
    const [managingField, setManagingField] = useState<string | null>(null);
    const { data, setData, post, put, processing, errors } = useForm({
        code: item?.code ?? '',
        name: item?.name ?? '',
        description: item?.description ?? '',
        sort_order: item?.sort_order ?? 0,
        is_active: item?.is_active ?? true,
        attributes: Object.fromEntries(
            fieldEntries.map(([key]) => [key, item?.attributes?.[key] !== undefined ? String(item.attributes[key]) : '']),
        ) as Record<string, string>,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (item) {
            put(route('settings.master-data.update', [type, item.id]), options);
        } else {
            post(route('settings.master-data.store', type), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {item ? 'Ubah' : 'Tambah'} {definition.label}
                        </DialogTitle>
                        {item?.is_system && <DialogDescription>Data baku sistem: kode tidak dapat diubah.</DialogDescription>}
                    </DialogHeader>
                    <div className="grid grid-cols-[1fr_2fr] gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="item-code">Kode</Label>
                            <Input
                                id="item-code"
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                disabled={item?.is_system}
                                required
                            />
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="item-name">Nama</Label>
                            <Input id="item-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            <InputError message={errors.name} />
                        </div>
                    </div>
                    {fieldEntries.map(([key, field]) => {
                        const canManageField = Boolean(field.manageable_options && (can.create || can.update || can.delete));

                        return (
                            <div key={key} className="grid gap-2">
                                <Label htmlFor={`attr-${key}`}>{field.label}</Label>
                                {field.type === 'select' ? (
                                    <>
                                        <div className="flex gap-2">
                                            <NativeSelect
                                                id={`attr-${key}`}
                                                value={data.attributes[key]}
                                                onChange={(e) => {
                                                    if (e.target.value === '__add_option__') {
                                                        setManagingField(key);
                                                        return;
                                                    }
                                                    setData('attributes', { ...data.attributes, [key]: e.target.value });
                                                }}
                                            >
                                                <option value="">Pilih…</option>
                                                {Object.entries(field.options ?? {}).map(([value, label]) => (
                                                    <option key={value} value={value}>
                                                        {label}
                                                    </option>
                                                ))}
                                                {data.attributes[key] !== '' &&
                                                    !(data.attributes[key] in (field.options ?? {})) &&
                                                    field.option_labels?.[data.attributes[key]] && (
                                                        <option value={data.attributes[key]}>
                                                            {field.option_labels[data.attributes[key]]} (Nonaktif)
                                                        </option>
                                                    )}
                                                {field.manageable_options && can.create && <option value="__add_option__">+ Tambah option</option>}
                                            </NativeSelect>
                                            {canManageField && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={`Kelola pilihan ${field.label}`}
                                                    title={`Tambah, ubah, atau hapus pilihan ${field.label}`}
                                                    onClick={() => setManagingField((prev) => (prev === key ? null : key))}
                                                >
                                                    <Settings2 className="size-4" />
                                                </Button>
                                            )}
                                        </div>
                                        {canManageField && managingField === key && (
                                            <FieldOptionsManager
                                                type={type}
                                                fieldKey={key}
                                                fieldLabel={field.label}
                                                options={field.options ?? {}}
                                                selectedValue={data.attributes[key]}
                                                can={can}
                                                onSelectValue={(nextVal) => setData('attributes', { ...data.attributes, [key]: nextVal })}
                                                onClose={() => setManagingField(null)}
                                            />
                                        )}
                                    </>
                                ) : (
                                    <Input
                                        id={`attr-${key}`}
                                        type={field.type === 'number' ? 'number' : 'text'}
                                        step="any"
                                        min={field.min}
                                        max={field.max}
                                        value={data.attributes[key]}
                                        onChange={(e) => setData('attributes', { ...data.attributes, [key]: e.target.value })}
                                    />
                                )}
                                {field.hint && <p className="text-muted-foreground text-xs">{field.hint}</p>}
                                <InputError message={errorFor(`attributes.${key}`)} />
                            </div>
                        );
                    })}
                    <div className="grid gap-2">
                        <Label htmlFor="item-description">Keterangan</Label>
                        <Input id="item-description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                    </div>
                    <div className="grid grid-cols-2 items-end gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="item-sort">Urutan tampil</Label>
                            <Input
                                id="item-sort"
                                type="number"
                                min={0}
                                value={data.sort_order}
                                onChange={(e) => setData('sort_order', Number(e.target.value))}
                            />
                        </div>
                        <label className="flex items-center gap-3 pb-2 text-sm">
                            <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                            Aktif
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

function FieldOptionsManager({
    type,
    fieldKey,
    fieldLabel,
    options,
    selectedValue,
    can,
    onSelectValue,
    onClose,
}: {
    type: string;
    fieldKey: string;
    fieldLabel: string;
    options: Record<string, string>;
    selectedValue: string;
    can: Props['can'];
    onSelectValue: (value: string) => void;
    onClose: () => void;
}) {
    const [newLabel, setNewLabel] = useState('');
    const [editingKey, setEditingKey] = useState<string | null>(null);
    const [editLabel, setEditLabel] = useState('');
    const [busy, setBusy] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);
    const pendingCreatedLabel = useRef<string | null>(null);
    const addInputRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        addInputRef.current?.focus();
    }, []);

    useEffect(() => {
        const target = pendingCreatedLabel.current;
        if (!target) {
            return;
        }
        const match = Object.entries(options).find(([, label]) => label.toLowerCase() === target.toLowerCase());
        if (match) {
            onSelectValue(match[0]);
            pendingCreatedLabel.current = null;
        }
    }, [options, onSelectValue]);

    const handleAdd = () => {
        const clean = newLabel.trim();
        if (!clean || busy) {
            return;
        }
        setBusy(true);
        setLocalError(null);
        pendingCreatedLabel.current = clean;
        router.post(
            route('settings.master-data.options.store', [type, fieldKey]),
            { label: clean },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setNewLabel(''),
                onError: (errs) => {
                    pendingCreatedLabel.current = null;
                    setLocalError(errs.label || errs.option || 'Gagal menambahkan pilihan.');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const handleUpdate = (optionKey: string) => {
        const clean = editLabel.trim();
        if (!clean || busy) {
            return;
        }
        setBusy(true);
        setLocalError(null);
        router.put(
            route('settings.master-data.options.update', [type, fieldKey, optionKey]),
            { label: clean },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setEditingKey(null);
                    setEditLabel('');
                },
                onError: (errs) => setLocalError(errs.label || errs.option || 'Gagal memperbarui pilihan.'),
                onFinish: () => setBusy(false),
            },
        );
    };

    const handleDelete = (optionKey: string) => {
        if (busy) {
            return;
        }
        setBusy(true);
        setLocalError(null);
        router.delete(route('settings.master-data.options.destroy', [type, fieldKey, optionKey]), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (selectedValue === optionKey) {
                    onSelectValue('');
                }
            },
            onError: (errs) => setLocalError(errs.option || errs.label || 'Gagal menghapus pilihan.'),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <div className="bg-muted/40 grid gap-2.5 rounded-lg border p-3">
            <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-semibold">Kelola Pilihan {fieldLabel}</span>
                <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={onClose}>
                    Selesai
                </Button>
            </div>

            {can.create && (
                <div className="flex gap-2">
                    <Input
                        ref={addInputRef}
                        value={newLabel}
                        placeholder="Nama pilihan baru…"
                        onChange={(e) => setNewLabel(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                handleAdd();
                            }
                        }}
                    />
                    <Button type="button" size="sm" disabled={busy || newLabel.trim() === ''} onClick={handleAdd}>
                        <Plus className="size-4" /> Tambah
                    </Button>
                </div>
            )}

            {localError && <p className="text-destructive text-xs">{localError}</p>}

            <div className="grid max-h-44 gap-1 overflow-y-auto">
                {Object.entries(options).map(([optionKey, optionLabel]) => (
                    <div key={optionKey} className="bg-background flex items-center justify-between gap-2 rounded-md border px-2.5 py-1.5 text-xs">
                        {editingKey === optionKey ? (
                            <>
                                <Input
                                    value={editLabel}
                                    className="h-7 text-xs"
                                    onChange={(e) => setEditLabel(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            handleUpdate(optionKey);
                                        }
                                    }}
                                />
                                <div className="flex shrink-0 gap-1">
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="size-7"
                                        disabled={busy || editLabel.trim() === ''}
                                        aria-label="Simpan pilihan"
                                        onClick={() => handleUpdate(optionKey)}
                                    >
                                        <Check className="size-3.5" />
                                    </Button>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="size-7"
                                        aria-label="Batal ubah pilihan"
                                        onClick={() => setEditingKey(null)}
                                    >
                                        <X className="size-3.5" />
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <>
                                <span className="truncate font-medium">{optionLabel}</span>
                                <div className="flex shrink-0 gap-1">
                                    {can.update && (
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="size-7"
                                            aria-label={`Ubah pilihan ${optionLabel}`}
                                            onClick={() => {
                                                setEditingKey(optionKey);
                                                setEditLabel(optionLabel);
                                                setLocalError(null);
                                            }}
                                        >
                                            <Pencil className="size-3.5" />
                                        </Button>
                                    )}
                                    {can.delete && (
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="text-destructive size-7"
                                            disabled={busy}
                                            aria-label={`Hapus pilihan ${optionLabel}`}
                                            onClick={() => handleDelete(optionKey)}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    )}
                                </div>
                            </>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
