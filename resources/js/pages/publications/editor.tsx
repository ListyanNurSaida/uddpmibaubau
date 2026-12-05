import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    BookmarkPlus,
    Check,
    Copy,
    Download,
    Eye,
    History,
    ImagePlus,
    Plus,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    Trash2,
    X,
} from 'lucide-react';
import { type ChangeEvent, type FormEvent, useMemo, useState } from 'react';

type DesignElement = {
    [key: string]: string | number | undefined;
    id: string;
    type: 'text' | 'badge' | 'shape' | 'image';
    text?: string;
    x_pct: number;
    y_pct: number;
    w_pct: number;
    h_pct: number;
    bg_color?: string;
    color?: string;
    font_size?: number;
    align?: 'left' | 'center' | 'right';
    asset_id?: number;
};

type DesignData = {
    [key: string]: string | boolean | DesignElement[];
    theme: string;
    background_color: string;
    header_color: string;
    accent_color: string;
    text_color: string;
    eyebrow: string;
    headline: string;
    subheadline: string;
    body_text: string;
    cta_text: string;
    show_logo: boolean;
    show_udd_footer: boolean;
    include_stock_widget: boolean;
    include_qr: boolean;
    qr_target: string;
    qr_url: string;
    qr_label: string;
    elements: DesignElement[];
};

type PublicationFormData = {
    [key: string]: string | number | boolean | null | DesignData;
    title: string;
    category: string;
    preset_key: string;
    width_px: number;
    height_px: number;
    is_template: boolean;
    source_publication_id: number | null;
    activity_id: string;
    save_new_version: boolean;
    change_note: string;
    design_data: DesignData;
};

interface PresetSpec {
    label: string;
    platform: string;
    width_px: number;
    height_px: number;
    aspect_ratio: string;
    safe_area: { top: number; right: number; bottom: number; left: number };
}

interface Props {
    publication: {
        id: number;
        code: string;
        title: string;
        category: string;
        preset_key: string;
        width_px: number;
        height_px: number;
        aspect_ratio: string;
        is_template: boolean;
        activity_id: number | null;
        design_data: DesignData;
        version: number;
        status: string;
        status_label: string;
        approval_note: string | null;
        approved_at: string | null;
    } | null;
    initial: {
        title: string;
        category: string;
        preset_key: string;
        width_px: number;
        height_px: number;
        is_template: boolean;
        source_publication_id: number | null;
        activity_id: number | null;
        design_data: DesignData;
    } | null;
    stockSnapshot: {
        groups: Array<{ blood_group: string; total_bags: number; level: string }>;
        updated_at_label: string;
        is_sample?: boolean;
    };
    assets: Array<{ id: number; original_name: string; preview_url: string }>;
    versions: Array<{
        id: number;
        version: number;
        title: string;
        width_px: number;
        height_px: number;
        change_note: string | null;
        creator_name: string;
        created_at: string;
    }>;
    approvals: Array<{
        id: number;
        action: string;
        from_status: string | null;
        to_status: string;
        note: string | null;
        actor_name: string;
        acted_at: string;
    }>;
    presets: Record<string, PresetSpec>;
    categories: Record<string, string>;
    dimensions: { min_px: number; max_px: number; min_ratio: number; max_ratio: number };
    activities: Array<{ id: number; code: string; title: string }>;
    udd: { name: string; short_name: string; city: string; phone?: string | null; whatsapp?: string | null; logo_url?: string | null };
    can: { update: boolean; approve: boolean; reject: boolean; export: boolean; create: boolean };
}

const statusTone: Record<string, StatusTone> = {
    draft: 'neutral',
    in_review: 'warning',
    approved: 'success',
    rejected: 'danger',
    archived: 'info',
};

export default function PublicationEditor({
    publication,
    initial,
    stockSnapshot,
    assets,
    versions,
    approvals,
    presets,
    categories,
    dimensions,
    activities,
    udd,
    can,
}: Props) {
    const isEdit = publication !== null;
    const seed = publication ?? initial!;
    const [showSafeArea, setShowSafeArea] = useState(true);
    const [rejectOpen, setRejectOpen] = useState(false);

    const form = useForm<PublicationFormData>({
        title: seed.title,
        category: seed.category,
        preset_key: seed.preset_key,
        width_px: seed.width_px,
        height_px: seed.height_px,
        is_template: seed.is_template,
        source_publication_id: initial?.source_publication_id ?? null,
        activity_id: seed.activity_id ? String(seed.activity_id) : '',
        save_new_version: false,
        change_note: '',
        design_data: seed.design_data,
    });

    const d = form.data.design_data;
    const presetSpec = presets[form.data.preset_key] ?? presets.custom;
    const canvasW = form.data.preset_key === 'custom' ? Number(form.data.width_px || 1080) : presetSpec.width_px;
    const canvasH = form.data.preset_key === 'custom' ? Number(form.data.height_px || 1080) : presetSpec.height_px;
    const ratio = canvasH > 0 ? canvasW / canvasH : 1;

    const dimensionWarning = useMemo(() => {
        if (canvasW < dimensions.min_px || canvasW > dimensions.max_px || canvasH < dimensions.min_px || canvasH > dimensions.max_px) {
            return `Dimensi harus antara ${dimensions.min_px} dan ${dimensions.max_px} px.`;
        }
        if (ratio < dimensions.min_ratio || ratio > dimensions.max_ratio) {
            return `Rasio aspek harus antara ${dimensions.min_ratio}:1 dan ${dimensions.max_ratio}:1.`;
        }
        return null;
    }, [canvasW, canvasH, ratio, dimensions]);

    const setDesign = <K extends keyof DesignData>(key: K, value: DesignData[K]) => {
        form.setData('design_data', { ...d, [key]: value });
    };

    const onPresetChange = (key: string) => {
        const next = presets[key] ?? presets.custom;
        form.setData((prev) => ({
            ...prev,
            preset_key: key,
            width_px: key === 'custom' ? prev.width_px : next.width_px,
            height_px: key === 'custom' ? prev.height_px : next.height_px,
        }));
    };

    const addElement = (type: DesignElement['type'], assetId?: number) => {
        const next: DesignElement = {
            id: `el-${Date.now()}`,
            type,
            text: type === 'badge' ? 'INFO RESMI' : type === 'text' ? 'Teks tambahan' : '',
            x_pct: 8,
            y_pct: type === 'image' ? 25 : 42,
            w_pct: type === 'image' ? 40 : 45,
            h_pct: type === 'image' ? 28 : 7,
            bg_color: '#FEE2E2',
            color: type === 'badge' ? '#991B1B' : d.text_color,
            font_size: 22,
            align: 'center',
            asset_id: assetId,
        };
        setDesign('elements', [...(d.elements ?? []), next]);
    };

    const updateElement = (id: string, patch: Partial<DesignElement>) => {
        setDesign(
            'elements',
            (d.elements ?? []).map((el) => (el.id === id ? { ...el, ...patch } : el)),
        );
    };

    const removeElement = (id: string) => {
        setDesign(
            'elements',
            (d.elements ?? []).filter((el) => el.id !== id),
        );
    };

    const submit = (e: FormEvent, saveNewVersion = false) => {
        e.preventDefault();
        if (isEdit && publication) {
            form.transform((data) => ({ ...data, save_new_version: saveNewVersion }));
            form.put(route('publications.update', publication.id), { preserveScroll: true });
        } else {
            form.post(route('publications.store'));
        }
    };

    const uploadAsset = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !publication) {
            return;
        }
        router.post(route('publications.assets.store', publication.id), { file }, { forceFormData: true, preserveScroll: true });
        e.target.value = '';
    };

    const qrPreviewUrl = `${route('publications.qr-preview')}?${new URLSearchParams({ target: d.qr_target || 'home', url: d.qr_url || '' }).toString()}`;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Studio Publikasi', href: '/publications' },
        { title: publication ? publication.code : 'Desain Baru', href: '#' },
    ];

    const safe = presetSpec.safe_area;
    const safeTopPct = (safe.top / canvasH) * 100;
    const safeRightPct = (safe.right / canvasW) * 100;
    const safeBottomPct = (safe.bottom / canvasH) * 100;
    const safeLeftPct = (safe.left / canvasW) * 100;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={publication ? `Studio — ${publication.title}` : 'Studio Publikasi Baru'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={publication ? `${publication.code} — ${publication.title}` : 'Desain Publikasi Baru'}
                    description={
                        publication
                            ? `${presetSpec.label} (${canvasW}×${canvasH} px) · Versi ${publication.version}`
                            : 'Atur ukuran kanvas, teks, warna, stok tervalidasi, QR, dan elemen layout.'
                    }
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('publications.index')}>
                                    <ArrowLeft /> Kembali
                                </Link>
                            </Button>
                            {publication && can.create && (
                                <>
                                    <Button variant="outline" onClick={() => router.post(route('publications.duplicate', publication.id))}>
                                        <Copy /> Duplikasi
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => router.post(route('publications.duplicate', publication.id), { as_template: true })}
                                    >
                                        <BookmarkPlus /> Jadikan Template
                                    </Button>
                                </>
                            )}
                            {publication && can.update && (publication.status === 'draft' || publication.status === 'rejected') && (
                                <Button onClick={() => router.post(route('publications.submit', publication.id))}>
                                    <Send /> Ajukan Persetujuan
                                </Button>
                            )}
                            {publication && can.approve && publication.status === 'in_review' && (
                                <Button onClick={() => router.post(route('publications.approve', publication.id))}>
                                    <Check /> Setujui Publikasi
                                </Button>
                            )}
                            {publication && can.reject && publication.status === 'in_review' && (
                                <Button variant="destructive" onClick={() => setRejectOpen(true)}>
                                    <X /> Tolak
                                </Button>
                            )}
                            {publication && (publication.status === 'approved' || publication.status === 'archived') && (
                                <Button variant="outline" onClick={() => router.post(route('publications.revise', publication.id))}>
                                    <RotateCcw /> Revisi Versi Baru
                                </Button>
                            )}
                            {publication && can.approve && publication.status === 'approved' && (
                                <Button variant="secondary" onClick={() => router.post(route('publications.archive', publication.id))}>
                                    <Archive /> Arsipkan
                                </Button>
                            )}
                        </>
                    }
                />

                {publication && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-sm">
                        <div className="flex items-center gap-2">
                            <StatusBadge label={publication.status_label} tone={statusTone[publication.status] ?? 'neutral'} />
                            <span className="text-muted-foreground text-xs">
                                {publication.approval_note
                                    ? `Catatan: ${publication.approval_note}`
                                    : publication.status === 'approved'
                                      ? 'Disetujui — siap diekspor ke PNG, JPG, atau PDF.'
                                      : 'Ekspor resmi aktif setelah materi disetujui.'}
                            </span>
                        </div>
                        {can.export && (
                            <div className="flex gap-2">
                                <Button size="sm" variant="outline" asChild>
                                    <a href={route('publications.export', { publication: publication.id, format: 'png' })}>
                                        <Download /> PNG
                                    </a>
                                </Button>
                                <Button size="sm" variant="outline" asChild>
                                    <a href={route('publications.export', { publication: publication.id, format: 'jpg' })}>
                                        <Download /> JPG
                                    </a>
                                </Button>
                                <Button size="sm" variant="outline" asChild>
                                    <a href={route('publications.export', { publication: publication.id, format: 'pdf' })}>
                                        <Download /> PDF
                                    </a>
                                </Button>
                            </div>
                        )}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-[440px_1fr]">
                    {/* Panel Editor Kiri */}
                    <form onSubmit={(e) => submit(e, false)} className="grid content-start gap-4 rounded-xl border p-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="pub-title">Judul Materi</Label>
                            <Input
                                id="pub-title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                disabled={!can.update}
                                required
                            />
                            {form.errors.title && <p className="text-destructive text-xs">{form.errors.title}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="pub-category">Kategori</Label>
                                <NativeSelect
                                    id="pub-category"
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                    disabled={!can.update}
                                >
                                    {Object.entries(categories).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="pub-activity">Tautkan Kegiatan</Label>
                                <NativeSelect
                                    id="pub-activity"
                                    value={form.data.activity_id}
                                    onChange={(e) => form.setData('activity_id', e.target.value)}
                                    disabled={!can.update}
                                >
                                    <option value="">Tidak ditautkan</option>
                                    {activities.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.code} — {a.title}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>

                        <div className="grid gap-2 border-t pt-3">
                            <Label htmlFor="pub-preset">Preset Ukuran Kanvas</Label>
                            <NativeSelect
                                id="pub-preset"
                                value={form.data.preset_key}
                                onChange={(e) => onPresetChange(e.target.value)}
                                disabled={!can.update}
                            >
                                {Object.entries(presets).map(([k, spec]) => (
                                    <option key={k} value={k}>
                                        {spec.label} ({spec.width_px}×{spec.height_px})
                                    </option>
                                ))}
                            </NativeSelect>
                            {form.data.preset_key === 'custom' && (
                                <div className="grid grid-cols-2 gap-2">
                                    <div className="grid gap-1">
                                        <Label htmlFor="pub-w" className="text-xs">
                                            Lebar (px)
                                        </Label>
                                        <Input
                                            id="pub-w"
                                            type="number"
                                            value={form.data.width_px}
                                            onChange={(e) => form.setData('width_px', Number(e.target.value))}
                                            disabled={!can.update}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="pub-h" className="text-xs">
                                            Tinggi (px)
                                        </Label>
                                        <Input
                                            id="pub-h"
                                            type="number"
                                            value={form.data.height_px}
                                            onChange={(e) => form.setData('height_px', Number(e.target.value))}
                                            disabled={!can.update}
                                        />
                                    </div>
                                </div>
                            )}
                            {dimensionWarning && <p className="text-destructive text-xs">{dimensionWarning}</p>}
                            {form.errors.width_px && <p className="text-destructive text-xs">{form.errors.width_px}</p>}
                        </div>

                        <div className="grid gap-2 border-t pt-3">
                            <span className="text-xs font-semibold">Warna Identitas Visual</span>
                            <div className="grid grid-cols-4 gap-2 text-xs">
                                <label className="grid gap-1">
                                    Latar
                                    <Input
                                        type="color"
                                        value={d.background_color}
                                        onChange={(e) => setDesign('background_color', e.target.value)}
                                        disabled={!can.update}
                                        className="h-9 p-1"
                                    />
                                </label>
                                <label className="grid gap-1">
                                    Header
                                    <Input
                                        type="color"
                                        value={d.header_color}
                                        onChange={(e) => setDesign('header_color', e.target.value)}
                                        disabled={!can.update}
                                        className="h-9 p-1"
                                    />
                                </label>
                                <label className="grid gap-1">
                                    Aksen PMI
                                    <Input
                                        type="color"
                                        value={d.accent_color}
                                        onChange={(e) => setDesign('accent_color', e.target.value)}
                                        disabled={!can.update}
                                        className="h-9 p-1"
                                    />
                                </label>
                                <label className="grid gap-1">
                                    Teks
                                    <Input
                                        type="color"
                                        value={d.text_color}
                                        onChange={(e) => setDesign('text_color', e.target.value)}
                                        disabled={!can.update}
                                        className="h-9 p-1"
                                    />
                                </label>
                            </div>
                        </div>

                        <div className="grid gap-2 border-t pt-3">
                            <span className="text-xs font-semibold">Konten Teks</span>
                            <Input
                                value={d.eyebrow}
                                onChange={(e) => setDesign('eyebrow', e.target.value)}
                                placeholder="Label atas (eyebrow)"
                                disabled={!can.update}
                            />
                            <Input
                                value={d.headline}
                                onChange={(e) => setDesign('headline', e.target.value)}
                                placeholder="Judul utama poster"
                                disabled={!can.update}
                            />
                            <Input
                                value={d.subheadline}
                                onChange={(e) => setDesign('subheadline', e.target.value)}
                                placeholder="Subjudul"
                                disabled={!can.update}
                            />
                            <Textarea
                                rows={3}
                                value={d.body_text}
                                onChange={(e) => setDesign('body_text', e.target.value)}
                                placeholder="Isi pesan / ajakan"
                                disabled={!can.update}
                            />
                            <Input
                                value={d.cta_text}
                                onChange={(e) => setDesign('cta_text', e.target.value)}
                                placeholder="Tombol / teks ajakan (CTA)"
                                disabled={!can.update}
                            />
                        </div>

                        <div className="grid gap-2 border-t pt-3 text-sm">
                            <span className="text-xs font-semibold">Komponen &amp; Data Dinamis</span>
                            <label className="flex items-center gap-2">
                                <Checkbox checked={d.show_logo} onCheckedChange={(c) => setDesign('show_logo', c === true)} disabled={!can.update} />
                                Tampilkan logo &amp; identitas UDD PMI
                            </label>
                            <label className="flex items-center gap-2">
                                <Checkbox
                                    checked={d.show_udd_footer}
                                    onCheckedChange={(c) => setDesign('show_udd_footer', c === true)}
                                    disabled={!can.update}
                                />
                                Tampilkan footer kontak resmi UDD
                            </label>
                            <div className="flex items-center justify-between gap-2">
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={d.include_stock_widget}
                                        onCheckedChange={(c) => setDesign('include_stock_widget', c === true)}
                                        disabled={!can.update}
                                    />
                                    Sertakan data stok darah tervalidasi
                                </label>
                                {publication && can.update && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => router.post(route('publications.refresh-stock', publication.id), {}, { preserveScroll: true })}
                                    >
                                        <RefreshCw className="size-3.5" /> Segarkan
                                    </Button>
                                )}
                            </div>
                            <label className="flex items-center gap-2">
                                <Checkbox
                                    checked={d.include_qr}
                                    onCheckedChange={(c) => setDesign('include_qr', c === true)}
                                    disabled={!can.update}
                                />
                                Sertakan QR Code tautan publik
                            </label>
                            {d.include_qr && (
                                <div className="grid gap-2 pl-6 text-xs">
                                    <NativeSelect value={d.qr_target} onChange={(e) => setDesign('qr_target', e.target.value)} disabled={!can.update}>
                                        <option value="home">Beranda Website UDD</option>
                                        <option value="stock">Halaman Stok Darah Publik</option>
                                        <option value="schedules">Halaman Jadwal Donor</option>
                                        <option value="requirements">Syarat &amp; Persiapan Donor</option>
                                        <option value="request">Formulir Permintaan Darah</option>
                                    </NativeSelect>
                                    <Input
                                        value={d.qr_url}
                                        onChange={(e) => setDesign('qr_url', e.target.value)}
                                        placeholder="Atau URL kustom (opsional, maks 106 karakter)"
                                        disabled={!can.update}
                                    />
                                    <Input
                                        value={d.qr_label}
                                        onChange={(e) => setDesign('qr_label', e.target.value)}
                                        placeholder="Label di bawah QR"
                                        disabled={!can.update}
                                    />
                                </div>
                            )}
                        </div>

                        <div className="grid gap-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold">Elemen Layout ({d.elements?.length ?? 0})</span>
                                {can.update && (
                                    <div className="flex gap-1">
                                        <Button type="button" size="sm" variant="outline" onClick={() => addElement('badge')}>
                                            <Plus className="size-3" /> Badge
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" onClick={() => addElement('text')}>
                                            <Plus className="size-3" /> Teks
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {(d.elements ?? []).map((el) => (
                                <div key={el.id} className="bg-muted/30 grid gap-1.5 rounded-lg border p-2 text-xs">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-medium uppercase">{el.type}</span>
                                        {can.update && (
                                            <Button type="button" size="sm" variant="ghost" onClick={() => removeElement(el.id)}>
                                                <Trash2 className="text-destructive size-3.5" />
                                            </Button>
                                        )}
                                    </div>
                                    {el.type !== 'image' && (
                                        <Input
                                            value={el.text ?? ''}
                                            onChange={(e) => updateElement(el.id, { text: e.target.value })}
                                            disabled={!can.update}
                                        />
                                    )}
                                    <div className="grid grid-cols-4 gap-1.5">
                                        <Input
                                            type="number"
                                            value={el.x_pct}
                                            onChange={(e) => updateElement(el.id, { x_pct: Number(e.target.value) })}
                                            placeholder="X%"
                                            disabled={!can.update}
                                        />
                                        <Input
                                            type="number"
                                            value={el.y_pct}
                                            onChange={(e) => updateElement(el.id, { y_pct: Number(e.target.value) })}
                                            placeholder="Y%"
                                            disabled={!can.update}
                                        />
                                        <Input
                                            type="number"
                                            value={el.w_pct}
                                            onChange={(e) => updateElement(el.id, { w_pct: Number(e.target.value) })}
                                            placeholder="L%"
                                            disabled={!can.update}
                                        />
                                        <Input
                                            type="number"
                                            value={el.h_pct}
                                            onChange={(e) => updateElement(el.id, { h_pct: Number(e.target.value) })}
                                            placeholder="T%"
                                            disabled={!can.update}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        {publication && can.update && (
                            <div className="grid gap-2 border-t pt-3">
                                <Label htmlFor="asset-upload" className="text-xs font-semibold">
                                    Gambar / Foto Pendukung
                                </Label>
                                <label
                                    htmlFor="asset-upload"
                                    className="hover:border-primary flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed py-2.5 text-xs"
                                >
                                    <ImagePlus className="size-4" /> Unggah gambar (JPG/PNG/WebP, maks 4 MB)
                                    <input
                                        id="asset-upload"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        className="sr-only"
                                        onChange={uploadAsset}
                                    />
                                </label>
                                {assets.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {assets.map((asset) => (
                                            <div key={asset.id} className="flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs">
                                                <img src={asset.preview_url} alt="" className="size-6 rounded object-cover" />
                                                <span className="max-w-28 truncate">{asset.original_name}</span>
                                                <Button type="button" size="sm" variant="ghost" onClick={() => addElement('image', asset.id)}>
                                                    Sisipkan
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        {can.update && (
                            <div className="grid gap-2 border-t pt-3">
                                <label className="flex items-center gap-2 text-xs">
                                    <Checkbox checked={form.data.is_template} onCheckedChange={(c) => form.setData('is_template', c === true)} />
                                    Tandai desain ini sebagai template tim
                                </label>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={form.processing || dimensionWarning !== null} className="flex-1">
                                        <Save /> {isEdit ? 'Simpan Draf' : 'Buat Draf Desain'}
                                    </Button>
                                    {isEdit && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={form.processing || dimensionWarning !== null}
                                            onClick={(e) => submit(e, true)}
                                        >
                                            Simpan Versi Baru
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}
                    </form>

                    {/* Panel Preview Kanvas & Riwayat Kanan */}
                    <div className="grid content-start gap-6">
                        <section className="grid gap-3 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="text-sm font-semibold">
                                    Preview Kanvas · {canvasW} × {canvasH} px ({presetSpec.label})
                                </div>
                                <Button type="button" size="sm" variant="outline" onClick={() => setShowSafeArea(!showSafeArea)}>
                                    <Eye className="size-3.5" /> {showSafeArea ? 'Sembunyikan Area Aman' : 'Tampilkan Area Aman'}
                                </Button>
                            </div>

                            <div className="bg-muted/40 flex justify-center overflow-auto rounded-xl border p-4">
                                <div
                                    className="relative flex w-full max-w-[540px] flex-col justify-between overflow-hidden rounded-lg shadow-lg"
                                    style={{
                                        aspectRatio: `${canvasW} / ${canvasH}`,
                                        backgroundColor: d.background_color,
                                        color: d.text_color,
                                    }}
                                >
                                    {/* Uploaded Image/Badge/Text Elements */}
                                    {(d.elements ?? []).map((el) => {
                                        const asset = el.asset_id ? assets.find((a) => a.id === el.asset_id) : undefined;
                                        return (
                                            <div
                                                key={el.id}
                                                className="pointer-events-none absolute flex items-center justify-center overflow-hidden rounded"
                                                style={{
                                                    left: `${el.x_pct}%`,
                                                    top: `${el.y_pct}%`,
                                                    width: `${el.w_pct}%`,
                                                    height: `${el.h_pct}%`,
                                                    backgroundColor: el.type === 'badge' || el.type === 'shape' ? el.bg_color : 'transparent',
                                                    color: el.color,
                                                }}
                                            >
                                                {el.type === 'image' && asset ? (
                                                    <img src={asset.preview_url} alt="" className="size-full object-cover" />
                                                ) : (
                                                    <span className="px-2 text-xs font-semibold">{el.text}</span>
                                                )}
                                            </div>
                                        );
                                    })}

                                    {/* Header */}
                                    <div
                                        className="relative z-10 flex items-center gap-3 px-6 py-4 text-white"
                                        style={{ backgroundColor: d.header_color, borderBottom: `4px solid ${d.accent_color}` }}
                                    >
                                        {d.show_logo && (
                                            <span
                                                className="inline-flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
                                                style={{ backgroundColor: d.accent_color }}
                                            >
                                                PMI
                                            </span>
                                        )}
                                        <div className="min-w-0">
                                            <div className="truncate text-[11px] font-bold tracking-wider uppercase">{d.eyebrow || udd.name}</div>
                                            <div className="truncate text-xs text-slate-300">{udd.short_name}</div>
                                        </div>
                                    </div>

                                    {/* Main Body */}
                                    <div className="relative z-10 flex flex-1 flex-col justify-between gap-3 p-6">
                                        <div className="grid gap-2">
                                            <h2 className="text-xl leading-tight font-bold md:text-2xl">{d.headline || form.data.title}</h2>
                                            {d.subheadline && (
                                                <p className="text-sm font-semibold" style={{ color: d.accent_color }}>
                                                    {d.subheadline}
                                                </p>
                                            )}
                                            {d.body_text && <p className="text-xs leading-relaxed whitespace-pre-line opacity-90">{d.body_text}</p>}

                                            {d.include_stock_widget && (
                                                <div className="mt-2 grid gap-1.5">
                                                    <div className="grid grid-cols-4 gap-2">
                                                        {(stockSnapshot.groups.length > 0
                                                            ? stockSnapshot.groups
                                                            : [
                                                                  { blood_group: 'A', total_bags: 0, level: 'Belum tersedia' },
                                                                  { blood_group: 'B', total_bags: 0, level: 'Belum tersedia' },
                                                                  { blood_group: 'O', total_bags: 0, level: 'Belum tersedia' },
                                                                  { blood_group: 'AB', total_bags: 0, level: 'Belum tersedia' },
                                                              ]
                                                        ).map((g) => (
                                                            <div
                                                                key={g.blood_group}
                                                                className="rounded-lg border bg-white p-2 text-slate-900 shadow-xs"
                                                            >
                                                                <div className="text-[10px] font-bold" style={{ color: d.accent_color }}>
                                                                    Gol. {g.blood_group}
                                                                </div>
                                                                <div className="text-base font-bold tabular-nums">{g.total_bags} Ktg</div>
                                                                <div className="truncate text-[10px] text-slate-500">{g.level}</div>
                                                            </div>
                                                        ))}
                                                    </div>
                                                    <div className="text-[10px] opacity-75">
                                                        {stockSnapshot.updated_at_label} · Konfirmasi akhir oleh petugas UDD.
                                                    </div>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex items-end justify-between gap-3 pt-2">
                                            {d.cta_text ? (
                                                <div
                                                    className="rounded-lg px-3 py-2 text-xs font-semibold text-white"
                                                    style={{ backgroundColor: d.accent_color }}
                                                >
                                                    {d.cta_text}
                                                </div>
                                            ) : (
                                                <span />
                                            )}
                                            {d.include_qr && (
                                                <div className="flex flex-col items-center gap-1 rounded-lg bg-white p-1.5 text-slate-900 shadow-xs">
                                                    <img src={qrPreviewUrl} alt="QR Code" className="size-16" />
                                                    {d.qr_label && <span className="text-[9px] font-medium">{d.qr_label}</span>}
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    {/* Footer */}
                                    {d.show_udd_footer && (
                                        <div
                                            className="relative z-10 truncate px-6 py-2.5 text-[10px] text-white"
                                            style={{ backgroundColor: d.header_color }}
                                        >
                                            {[udd.name, udd.city, udd.phone ? `Telp: ${udd.phone}` : null].filter(Boolean).join(' · ')}
                                        </div>
                                    )}

                                    {/* Safe Area Overlay */}
                                    {showSafeArea && (
                                        <div
                                            className="pointer-events-none absolute z-20 rounded border-2 border-dashed border-amber-400/90"
                                            style={{
                                                top: `${safeTopPct}%`,
                                                right: `${safeRightPct}%`,
                                                bottom: `${safeBottomPct}%`,
                                                left: `${safeLeftPct}%`,
                                            }}
                                        >
                                            <span className="bg-amber-400 px-1.5 py-0.5 text-[9px] font-bold text-slate-950">AREA AMAN</span>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </section>

                        {publication && (
                            <div className="grid gap-4 md:grid-cols-2">
                                <section className="grid gap-2 rounded-xl border p-4">
                                    <div className="flex items-center gap-2 text-sm font-semibold">
                                        <History className="size-4" /> Riwayat Versi ({versions.length})
                                    </div>
                                    <div className="divide-y text-xs">
                                        {versions.map((v) => (
                                            <div key={v.id} className="py-2">
                                                <div className="font-medium">
                                                    Versi {v.version} — {v.width_px}×{v.height_px} px
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {v.change_note ?? 'Pembaruan'} · {v.creator_name} ({formatDateTime(v.created_at)})
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </section>

                                <section className="grid gap-2 rounded-xl border p-4">
                                    <div className="text-sm font-semibold">Riwayat Persetujuan</div>
                                    <div className="divide-y text-xs">
                                        {approvals.map((ap) => (
                                            <div key={ap.id} className="py-2">
                                                <div className="font-medium">
                                                    {ap.action} ({ap.from_status ?? 'baru'} → {ap.to_status})
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {ap.actor_name} · {formatDateTime(ap.acted_at)}
                                                </div>
                                                {ap.note && <div className="mt-0.5">Catatan: {ap.note}</div>}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {publication && (
                <ConfirmDialog
                    open={rejectOpen}
                    onOpenChange={setRejectOpen}
                    title="Tolak Materi Publikasi"
                    description="Masukkan alasan penolakan agar penyusun dapat memperbaiki desain."
                    confirmLabel="Tolak Materi"
                    destructive
                    requireReason
                    onConfirm={(reason) => {
                        router.post(route('publications.reject', publication.id), { reason }, { onSuccess: () => setRejectOpen(false) });
                    }}
                />
            )}
        </AppLayout>
    );
}
