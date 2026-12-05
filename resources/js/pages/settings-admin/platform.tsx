import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound, LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler } from 'react';

type IntegrationItem = {
    provider: string;
    name: string;
    description: string;
    enabled: boolean;
    endpoint_url: string;
    auth_type: string;
    has_api_key: boolean;
    api_key_masked: string | null;
    has_webhook_secret: boolean;
    webhook_secret_masked: string | null;
    updated_at: string | null;
};

type PublicationFields = {
    default_preset: string;
    min_px: number;
    max_px: number;
    jpg_quality: number;
    png_compression: number;
    [key: string]: string | number;
};

type ExportFields = {
    queue_threshold: number;
    export_retention_days: number;
    max_range_days: number;
    default_format: string;
    csv_delimiter: string;
    pdf_orientation: string;
    [key: string]: string | number;
};

type BackupFields = {
    auto_enabled: boolean;
    schedule_frequency: string;
    schedule_time: string;
    daily_retention_days: number;
    weekly_retention_weeks: number;
    monthly_retention_months: number;
    compress: boolean;
    include_media: boolean;
    offsite_enabled: boolean;
    offsite_label: string;
    [key: string]: string | number | boolean;
};

type AuditFields = {
    retention_days: number;
    log_exports: boolean;
    log_sensitive_views: boolean;
    [key: string]: number | boolean;
};

interface Props {
    publications: {
        default_preset: string;
        min_px: number;
        max_px: number;
        jpg_quality: number;
        png_compression: number;
        presets: Array<{ value: string; label: string }>;
    };
    exports: ExportFields;
    backup: BackupFields;
    audit: AuditFields;
    integrations: IntegrationItem[];
    can: {
        updateSystem: boolean;
        viewBackup: boolean;
        updateBackup: boolean;
        viewIntegrations: boolean;
        updateIntegrations: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pusat Pengaturan', href: '/settings/hub' },
    { title: 'Platform, Ekspor & API', href: '/settings/platform' },
];

function IntegrationCard({ item, canUpdate }: { item: IntegrationItem; canUpdate: boolean }) {
    const form = useForm<{
        enabled: boolean;
        endpoint_url: string;
        auth_type: string;
        api_key: string;
        webhook_secret: string;
        [key: string]: string | boolean;
    }>({
        enabled: item.enabled,
        endpoint_url: item.endpoint_url,
        auth_type: item.auth_type || 'bearer',
        api_key: '',
        webhook_secret: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.put(route('settings.platform.integrations', item.provider), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('api_key', '');
                form.setData('webhook_secret', '');
            },
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">{item.name}</h3>
                    <p className="text-muted-foreground text-xs">{item.description}</p>
                </div>
                <Badge variant={item.enabled ? 'default' : 'outline'}>{item.enabled ? 'Aktif' : 'Nonaktif'}</Badge>
            </div>

            <fieldset disabled={!canUpdate} className="grid gap-3">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.enabled} onCheckedChange={(checked) => form.setData('enabled', Boolean(checked))} />
                    Aktifkan integrasi ini
                </label>

                <div className="grid gap-3 md:grid-cols-3">
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor={`url-${item.provider}`}>URL Endpoint</Label>
                        <Input
                            id={`url-${item.provider}`}
                            type="url"
                            value={form.data.endpoint_url}
                            onChange={(e) => form.setData('endpoint_url', e.target.value)}
                            placeholder="https://api.contoh.go.id/v1"
                        />
                        <InputError message={form.errors.endpoint_url} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`auth-${item.provider}`}>Autentikasi</Label>
                        <NativeSelect
                            id={`auth-${item.provider}`}
                            value={form.data.auth_type}
                            onChange={(e) => form.setData('auth_type', e.target.value)}
                        >
                            <option value="bearer">Bearer Token</option>
                            <option value="api_key">Header API Key</option>
                            <option value="basic">Basic Auth</option>
                        </NativeSelect>
                    </div>
                </div>

                <div className="grid gap-3 md:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor={`key-${item.provider}`}>Kunci API Baru {item.has_api_key ? `(Tersimpan: ${item.api_key_masked})` : ''}</Label>
                        <Input
                            id={`key-${item.provider}`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.api_key}
                            onChange={(e) => form.setData('api_key', e.target.value)}
                            placeholder={item.has_api_key ? 'Kosongkan untuk mempertahankan kunci saat ini' : 'Masukkan API key'}
                        />
                        <InputError message={form.errors.api_key} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`wh-${item.provider}`}>
                            Webhook Secret Baru {item.has_webhook_secret ? `(Tersimpan: ${item.webhook_secret_masked})` : ''}
                        </Label>
                        <Input
                            id={`wh-${item.provider}`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.webhook_secret}
                            onChange={(e) => form.setData('webhook_secret', e.target.value)}
                            placeholder={item.has_webhook_secret ? 'Kosongkan untuk mempertahankan rahasia saat ini' : 'Opsional'}
                        />
                        <InputError message={form.errors.webhook_secret} />
                    </div>
                </div>
            </fieldset>

            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                <span className="text-muted-foreground text-xs">
                    {item.updated_at ? `Diperbarui ${formatDateTime(item.updated_at)}` : 'Belum dikonfigurasi'}
                </span>
                {canUpdate && (
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? <LoaderCircle className="animate-spin" /> : <KeyRound />}
                        Simpan Terenkripsi
                    </Button>
                )}
            </div>
        </form>
    );
}

export default function PlatformSettings({ publications, exports: exportCfg, backup, audit, integrations, can }: Props) {
    const pubForm = useForm<PublicationFields>({
        default_preset: publications.default_preset,
        min_px: publications.min_px,
        max_px: publications.max_px,
        jpg_quality: publications.jpg_quality,
        png_compression: publications.png_compression,
    });

    const exportForm = useForm<ExportFields>({
        queue_threshold: exportCfg.queue_threshold,
        export_retention_days: exportCfg.export_retention_days,
        max_range_days: exportCfg.max_range_days,
        default_format: exportCfg.default_format,
        csv_delimiter: exportCfg.csv_delimiter,
        pdf_orientation: exportCfg.pdf_orientation,
    });

    const backupForm = useForm<BackupFields>({
        auto_enabled: backup.auto_enabled,
        schedule_frequency: backup.schedule_frequency,
        schedule_time: backup.schedule_time,
        daily_retention_days: backup.daily_retention_days,
        weekly_retention_weeks: backup.weekly_retention_weeks,
        monthly_retention_months: backup.monthly_retention_months,
        compress: backup.compress,
        include_media: backup.include_media,
        offsite_enabled: backup.offsite_enabled,
        offsite_label: backup.offsite_label,
    });

    const auditForm = useForm<AuditFields>({
        retention_days: audit.retention_days,
        log_exports: audit.log_exports,
        log_sensitive_views: audit.log_sensitive_views,
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Platform, Ekspor & Integrasi API" />
            <div className="flex max-w-5xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Platform, Ekspor, Backup & API"
                    description="Kelola preset Studio Publikasi, parameter ekspor laporan, kebijakan backup dan retensi audit, serta kredensial integrasi API terenkripsi."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('settings.center')}>
                                <ArrowLeft /> Pusat Pengaturan
                            </Link>
                        </Button>
                    }
                />

                <form
                    id="publikasi"
                    onSubmit={(e) => {
                        e.preventDefault();
                        pubForm.put(route('settings.platform.publications'), { preserveScroll: true });
                    }}
                    className="grid gap-4 rounded-xl border p-5"
                >
                    <h2 className="font-semibold">Preset Ukuran &amp; Ekspor Studio Publikasi</h2>
                    <fieldset disabled={!can.updateSystem} className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-1.5 md:col-span-3">
                            <Label htmlFor="pub-preset">Preset Bawaan Kanvas</Label>
                            <NativeSelect
                                id="pub-preset"
                                value={pubForm.data.default_preset}
                                onChange={(e) => pubForm.setData('default_preset', e.target.value)}
                            >
                                {publications.presets.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pub-min">Dimensi Min (px)</Label>
                            <Input
                                id="pub-min"
                                type="number"
                                value={pubForm.data.min_px}
                                onChange={(e) => pubForm.setData('min_px', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pub-max">Dimensi Maks (px)</Label>
                            <Input
                                id="pub-max"
                                type="number"
                                value={pubForm.data.max_px}
                                onChange={(e) => pubForm.setData('max_px', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pub-jpg">Kualitas JPG (%)</Label>
                            <Input
                                id="pub-jpg"
                                type="number"
                                value={pubForm.data.jpg_quality}
                                onChange={(e) => pubForm.setData('jpg_quality', Number(e.target.value))}
                            />
                        </div>
                    </fieldset>
                    {can.updateSystem && (
                        <Button type="submit" disabled={pubForm.processing} className="self-start">
                            {pubForm.processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan Publikasi
                        </Button>
                    )}
                </form>

                <form
                    id="ekspor"
                    onSubmit={(e) => {
                        e.preventDefault();
                        exportForm.put(route('settings.platform.exports'), { preserveScroll: true });
                    }}
                    className="grid gap-4 rounded-xl border p-5"
                >
                    <h2 className="font-semibold">Pengaturan Ekspor &amp; Antrean Laporan</h2>
                    <fieldset disabled={!can.updateSystem} className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-queue">Ambang Antrean Latar Belakang (baris)</Label>
                            <Input
                                id="exp-queue"
                                type="number"
                                value={exportForm.data.queue_threshold}
                                onChange={(e) => exportForm.setData('queue_threshold', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-ret">Retensi File Ekspor (hari)</Label>
                            <Input
                                id="exp-ret"
                                type="number"
                                value={exportForm.data.export_retention_days}
                                onChange={(e) => exportForm.setData('export_retention_days', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-range">Maks. Rentang Hari Ekspor</Label>
                            <Input
                                id="exp-range"
                                type="number"
                                value={exportForm.data.max_range_days}
                                onChange={(e) => exportForm.setData('max_range_days', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-fmt">Format Bawaan</Label>
                            <NativeSelect
                                id="exp-fmt"
                                value={exportForm.data.default_format}
                                onChange={(e) => exportForm.setData('default_format', e.target.value)}
                            >
                                <option value="xlsx">Excel (.xlsx)</option>
                                <option value="pdf">PDF (.pdf)</option>
                                <option value="csv">CSV (.csv)</option>
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-delim">Pemisah CSV</Label>
                            <NativeSelect
                                id="exp-delim"
                                value={exportForm.data.csv_delimiter}
                                onChange={(e) => exportForm.setData('csv_delimiter', e.target.value)}
                            >
                                <option value=";">Titik koma (;)</option>
                                <option value=",">Koma (,)</option>
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="exp-pdf">Orientasi PDF Bawaan</Label>
                            <NativeSelect
                                id="exp-pdf"
                                value={exportForm.data.pdf_orientation}
                                onChange={(e) => exportForm.setData('pdf_orientation', e.target.value)}
                            >
                                <option value="portrait">Portrait</option>
                                <option value="landscape">Landscape</option>
                            </NativeSelect>
                        </div>
                    </fieldset>
                    {can.updateSystem && (
                        <Button type="submit" disabled={exportForm.processing} className="self-start">
                            {exportForm.processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan Ekspor
                        </Button>
                    )}
                </form>

                {can.viewBackup && (
                    <form
                        id="backup"
                        onSubmit={(e) => {
                            e.preventDefault();
                            backupForm.put(route('settings.platform.backup'), { preserveScroll: true });
                        }}
                        className="grid gap-4 rounded-xl border p-5"
                    >
                        <h2 className="font-semibold">Kebijakan Backup &amp; Retensi</h2>
                        <fieldset disabled={!can.updateBackup} className="grid gap-4">
                            <div className="flex flex-wrap gap-6">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={backupForm.data.auto_enabled}
                                        onCheckedChange={(checked) => backupForm.setData('auto_enabled', Boolean(checked))}
                                    />
                                    Backup otomatis terjadwal aktif
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={backupForm.data.compress}
                                        onCheckedChange={(checked) => backupForm.setData('compress', Boolean(checked))}
                                    />
                                    Kompresi arsip (`.sql.gz`)
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={backupForm.data.include_media}
                                        onCheckedChange={(checked) => backupForm.setData('include_media', Boolean(checked))}
                                    />
                                    Sertakan backup dokumen/media terpisah
                                </label>
                            </div>
                            <div className="grid gap-4 md:grid-cols-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-freq">Frekuensi</Label>
                                    <NativeSelect
                                        id="bk-freq"
                                        value={backupForm.data.schedule_frequency}
                                        onChange={(e) => backupForm.setData('schedule_frequency', e.target.value)}
                                    >
                                        <option value="daily">Harian</option>
                                        <option value="weekly">Mingguan</option>
                                    </NativeSelect>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-time">Jam Eksekusi</Label>
                                    <Input
                                        id="bk-time"
                                        type="time"
                                        value={backupForm.data.schedule_time}
                                        onChange={(e) => backupForm.setData('schedule_time', e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-daily">Retensi Harian (hari)</Label>
                                    <Input
                                        id="bk-daily"
                                        type="number"
                                        value={backupForm.data.daily_retention_days}
                                        onChange={(e) => backupForm.setData('daily_retention_days', Number(e.target.value))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-weekly">Retensi Mingguan (minggu)</Label>
                                    <Input
                                        id="bk-weekly"
                                        type="number"
                                        value={backupForm.data.weekly_retention_weeks}
                                        onChange={(e) => backupForm.setData('weekly_retention_weeks', Number(e.target.value))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-monthly">Retensi Bulanan (bulan)</Label>
                                    <Input
                                        id="bk-monthly"
                                        type="number"
                                        value={backupForm.data.monthly_retention_months}
                                        onChange={(e) => backupForm.setData('monthly_retention_months', Number(e.target.value))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-offsite">Label Lokasi Off-Site</Label>
                                    <Input
                                        id="bk-offsite"
                                        value={backupForm.data.offsite_label}
                                        onChange={(e) => backupForm.setData('offsite_label', e.target.value)}
                                        placeholder="Contoh: NAS Terenkripsi / Bucket S3"
                                    />
                                </div>
                            </div>
                        </fieldset>
                        {can.updateBackup && (
                            <Button type="submit" disabled={backupForm.processing} className="self-start">
                                {backupForm.processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan Kebijakan Backup
                            </Button>
                        )}
                    </form>
                )}

                <form
                    id="audit"
                    onSubmit={(e) => {
                        e.preventDefault();
                        auditForm.put(route('settings.platform.audit'), { preserveScroll: true });
                    }}
                    className="grid gap-4 rounded-xl border p-5"
                >
                    <h2 className="font-semibold">Kebijakan Audit &amp; Retensi Data</h2>
                    <fieldset disabled={!can.updateSystem} className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="aud-ret">Masa Simpan Log Audit (hari)</Label>
                            <Input
                                id="aud-ret"
                                type="number"
                                value={auditForm.data.retention_days}
                                onChange={(e) => auditForm.setData('retention_days', Number(e.target.value))}
                            />
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={auditForm.data.log_exports}
                                onCheckedChange={(checked) => auditForm.setData('log_exports', Boolean(checked))}
                            />
                            Catat seluruh ekspor data
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={auditForm.data.log_sensitive_views}
                                onCheckedChange={(checked) => auditForm.setData('log_sensitive_views', Boolean(checked))}
                            />
                            Catat akses identitas medis/pasien
                        </label>
                    </fieldset>
                    {can.updateSystem && (
                        <Button type="submit" disabled={auditForm.processing} className="self-start">
                            {auditForm.processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan Kebijakan Audit
                        </Button>
                    )}
                </form>

                {can.viewIntegrations && (
                    <section id="integrasi" className="grid gap-4 rounded-xl border p-5">
                        <div>
                            <h2 className="font-semibold">Integrasi API &amp; Kredensial Terenkripsi</h2>
                            <p className="text-muted-foreground text-xs">
                                Kunci API dan rahasia webhook dienkripsi sebelum disimpan ke database dan tidak pernah ditampilkan ulang dalam bentuk
                                teks biasa maupun di log audit.
                            </p>
                        </div>
                        <div className="grid gap-4">
                            {integrations.map((item) => (
                                <IntegrationCard key={item.provider} item={item} canUpdate={can.updateIntegrations} />
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
