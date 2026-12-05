import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import EmptyState from '@/components/shared/empty-state';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import SignaturePad from '@/components/shared/signature-pad';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, PenLine, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Signatory {
    id: number;
    employee_id: number | null;
    name: string;
    position_title: string;
    identity_number: string | null;
    document_types: string[];
    is_active: boolean;
    valid_from: string | null;
    valid_until: string | null;
    employee: { id: number; name: string; employee_number: string } | null;
    signature_url: string | null;
    stamp_url: string | null;
}

interface Props {
    signatories: Signatory[];
    employees: Array<{ id: number; name: string; employee_number: string }>;
    documentTypes: Array<{ value: string; label: string }>;
    can: { create: boolean; update: boolean; delete: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pejabat Penandatangan', href: '/settings/signatories' }];

export default function Signatories({ signatories, employees, documentTypes, can }: Props) {
    const [editing, setEditing] = useState<Signatory | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Signatory | null>(null);
    const typeLabel = (value: string) => documentTypes.find((item) => item.value === value)?.label ?? value;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pejabat Penandatangan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pejabat Penandatangan"
                    description="Pejabat yang berwenang menandatangani surat, laporan, dan berita acara. Gambar tanda tangan & stempel disimpan privat."
                    actions={
                        can.create && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Tambah Penandatangan
                            </Button>
                        )
                    }
                />

                {signatories.length === 0 ? (
                    <EmptyState
                        icon={PenLine}
                        title="Belum ada pejabat penandatangan"
                        description="Tambahkan pejabat sesuai SK/otorisasi yang berlaku."
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {signatories.map((signatory) => (
                            <article key={signatory.id} className="grid content-start gap-3 rounded-xl border p-5">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="font-semibold">{signatory.name}</p>
                                        <p className="text-muted-foreground text-sm">{signatory.position_title}</p>
                                        {signatory.identity_number && (
                                            <p className="text-muted-foreground text-xs">NIP/NIK {signatory.identity_number}</p>
                                        )}
                                    </div>
                                    <StatusBadge
                                        label={signatory.is_active ? 'Aktif' : 'Nonaktif'}
                                        tone={signatory.is_active ? 'success' : 'neutral'}
                                    />
                                </div>
                                <div className="flex flex-wrap gap-1">
                                    {signatory.document_types.map((type) => (
                                        <span key={type} className="bg-muted rounded-md px-2 py-0.5 text-xs">
                                            {typeLabel(type)}
                                        </span>
                                    ))}
                                </div>
                                {(signatory.valid_from || signatory.valid_until) && (
                                    <p className="text-muted-foreground text-xs">
                                        Berlaku {signatory.valid_from ? formatDate(signatory.valid_from) : '…'} –{' '}
                                        {signatory.valid_until ? formatDate(signatory.valid_until) : 'seterusnya'}
                                    </p>
                                )}
                                <div className="grid grid-cols-2 gap-2">
                                    {(['signature_url', 'stamp_url'] as const).map((key) => (
                                        <div key={key} className="bg-muted/40 flex h-20 items-center justify-center rounded-lg border border-dashed">
                                            {signatory[key] ? (
                                                <img
                                                    src={signatory[key] ?? undefined}
                                                    alt={key === 'signature_url' ? 'Tanda tangan' : 'Stempel'}
                                                    className="max-h-16 object-contain"
                                                />
                                            ) : (
                                                <span className="text-muted-foreground text-xs">
                                                    {key === 'signature_url' ? 'Tanpa tanda tangan' : 'Tanpa stempel'}
                                                </span>
                                            )}
                                        </div>
                                    ))}
                                </div>
                                <div className="flex gap-1">
                                    {can.update && (
                                        <Button size="sm" variant="outline" onClick={() => setEditing(signatory)}>
                                            <Pencil /> Ubah
                                        </Button>
                                    )}
                                    {can.delete && (
                                        <Button size="sm" variant="ghost" className="text-destructive" onClick={() => setDeleting(signatory)}>
                                            <Trash2 /> Arsipkan
                                        </Button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </div>

            {editing !== null && (
                <SignatoryDialog
                    signatory={editing === 'new' ? null : editing}
                    employees={employees}
                    documentTypes={documentTypes}
                    onClose={() => setEditing(null)}
                />
            )}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Arsipkan ${deleting?.name}?`}
                description="Pejabat yang diarsipkan tidak dapat dipilih pada dokumen baru."
                confirmLabel="Arsipkan"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.signatories.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })
                }
            />
        </AppLayout>
    );
}

function SignatoryDialog({
    signatory,
    employees,
    documentTypes,
    onClose,
}: {
    signatory: Signatory | null;
    employees: Props['employees'];
    documentTypes: Props['documentTypes'];
    onClose: () => void;
}) {
    const [sigMode, setSigMode] = useState<'draw' | 'upload'>('draw');
    const { data, setData, post, processing, errors, transform } = useForm<{
        employee_id: string;
        name: string;
        position_title: string;
        identity_number: string;
        document_types: string[];
        valid_from: string;
        valid_until: string;
        is_active: boolean;
        signature: File | null;
        signature_data: string;
        stamp: File | null;
    }>({
        employee_id: signatory?.employee_id ? String(signatory.employee_id) : '',
        name: signatory?.name ?? '',
        position_title: signatory?.position_title ?? '',
        identity_number: signatory?.identity_number ?? '',
        document_types: signatory?.document_types ?? ['letter'],
        valid_from: signatory?.valid_from ?? '',
        valid_until: signatory?.valid_until ?? '',
        is_active: signatory?.is_active ?? true,
        signature: null,
        signature_data: '',
        stamp: null,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((values) => ({
            ...values,
            employee_id: values.employee_id || null,
            identity_number: values.identity_number || null,
            valid_from: values.valid_from || null,
            valid_until: values.valid_until || null,
            ...(signatory ? { _method: 'put' } : {}),
        }));
        post(signatory ? route('settings.signatories.update', signatory.id) : route('settings.signatories.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const pickEmployee = (id: string) => {
        const employee = employees.find((item) => String(item.id) === id);
        setData((current) => ({ ...current, employee_id: id, name: employee && !current.name ? employee.name : current.name }));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{signatory ? 'Ubah Penandatangan' : 'Tambah Penandatangan'}</DialogTitle>
                        <DialogDescription>Unggah tanda tangan dan stempel hanya bila telah ada otorisasi tertulis.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="sign-employee">Pegawai (opsional)</Label>
                        <NativeSelect id="sign-employee" value={data.employee_id} onChange={(e) => pickEmployee(e.target.value)}>
                            <option value="">Bukan pegawai terdaftar</option>
                            {employees.map((employee) => (
                                <option key={employee.id} value={employee.id}>
                                    {employee.name} ({employee.employee_number})
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="sign-name">Nama & gelar</Label>
                            <Input id="sign-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sign-title">Jabatan</Label>
                            <Input id="sign-title" value={data.position_title} onChange={(e) => setData('position_title', e.target.value)} required />
                            <InputError message={errors.position_title} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="sign-id">NIP/NIK (opsional)</Label>
                        <Input id="sign-id" value={data.identity_number} onChange={(e) => setData('identity_number', e.target.value)} />
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Berwenang menandatangani</legend>
                        {documentTypes.map((type) => (
                            <label key={type.value} className="flex items-center gap-3 text-sm">
                                <Checkbox
                                    checked={data.document_types.includes(type.value)}
                                    onCheckedChange={(checked) =>
                                        setData(
                                            'document_types',
                                            checked === true
                                                ? [...data.document_types, type.value]
                                                : data.document_types.filter((value) => value !== type.value),
                                        )
                                    }
                                />
                                {type.label}
                            </label>
                        ))}
                        <InputError message={errors.document_types} />
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="sign-from">Berlaku mulai</Label>
                            <Input id="sign-from" type="date" value={data.valid_from} onChange={(e) => setData('valid_from', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sign-until">Berlaku sampai</Label>
                            <Input id="sign-until" type="date" value={data.valid_until} onChange={(e) => setData('valid_until', e.target.value)} />
                            <InputError message={errors.valid_until} />
                        </div>
                    </div>
                    <div className="grid gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Label>Tanda tangan (opsional)</Label>
                            <div className="flex gap-1 text-xs">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSigMode('draw');
                                        setData('signature', null);
                                    }}
                                    className={`rounded-md border px-2 py-1 ${sigMode === 'draw' ? 'border-primary bg-primary/10 font-medium' : 'border-border'}`}
                                >
                                    Gambar Langsung
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSigMode('upload');
                                        setData('signature_data', '');
                                    }}
                                    className={`rounded-md border px-2 py-1 ${sigMode === 'upload' ? 'border-primary bg-primary/10 font-medium' : 'border-border'}`}
                                >
                                    Unggah PNG
                                </button>
                            </div>
                        </div>
                        {sigMode === 'draw' ? (
                            <SignaturePad
                                label="Area gambar spesimen tanda tangan"
                                height={130}
                                onChange={(url) => setData('signature_data', url ?? '')}
                            />
                        ) : (
                            <Input
                                id="sign-signature"
                                type="file"
                                accept="image/png"
                                onChange={(e) => setData('signature', e.target.files?.[0] ?? null)}
                            />
                        )}
                        <InputError message={errorFor('signature')} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="sign-stamp">Stempel (PNG transparan, opsional)</Label>
                        <Input id="sign-stamp" type="file" accept="image/png" onChange={(e) => setData('stamp', e.target.files?.[0] ?? null)} />
                        <InputError message={errorFor('stamp')} />
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked === true)} />
                        Aktif
                    </label>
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
