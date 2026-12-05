import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ImageUp, LoaderCircle, Trash2, TriangleAlert } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useRef, useState } from 'react';

type Profile = Record<string, string> & { social: Record<string, string> };

interface Asset {
    name: string;
    label: string;
    accept: string;
    max_kb: number;
    url: string | null;
}

interface Option {
    value: string;
    label: string;
}

interface Props {
    profile: Profile;
    assets: Asset[];
    system: {
        timezone: string;
        date_format: string;
        locale: string;
        report_header_title: string;
        report_footer_text: string;
        report_show_logo: boolean;
    };
    table: { per_page_options: number[]; default_per_page: number; allow_all: boolean; max_rows: number };
    options: { timezones: Option[]; date_formats: Option[]; locales: Option[]; per_page: number[] };
    can: { updateProfile: boolean; updateSystem: boolean };
}

type Tab = 'profile' | 'assets' | 'system';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pengaturan Umum', href: '/settings/general' }];

function Field({
    label,
    htmlFor,
    error,
    hint,
    children,
    className,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-2', className)}>
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export default function GeneralSettings(props: Props) {
    const [tab, setTab] = useState<Tab>('profile');
    const tabs: Array<{ key: Tab; label: string }> = [
        { key: 'profile', label: 'Profil UDD' },
        { key: 'assets', label: 'Logo & Aset Identitas' },
        { key: 'system', label: 'Sistem, Laporan & Tabel' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Umum" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title="Pengaturan Umum" description="Identitas UDD dipakai di landing page, dokumen, laporan, dan aplikasi internal." />
                <div role="tablist" className="flex gap-1 overflow-x-auto border-b">
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            role="tab"
                            aria-selected={tab === item.key}
                            onClick={() => setTab(item.key)}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap',
                                tab === item.key ? 'border-primary text-primary' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
                {tab === 'profile' && <ProfileForm profile={props.profile} editable={props.can.updateProfile} />}
                {tab === 'assets' && <AssetList assets={props.assets} editable={props.can.updateProfile} />}
                {tab === 'system' && (
                    <SystemForm system={props.system} table={props.table} options={props.options} editable={props.can.updateSystem} />
                )}
            </div>
        </AppLayout>
    );
}

function ProfileForm({ profile, editable }: { profile: Profile; editable: boolean }) {
    const { data, setData, put, processing, errors, isDirty } = useForm(profile);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.general.profile'), { preserveScroll: true });
    };

    const text = (key: string, label: string, options: { hint?: string; type?: string; className?: string } = {}) => (
        <Field label={label} htmlFor={key} error={errors[key as keyof typeof errors]} hint={options.hint} className={options.className}>
            <Input
                id={key}
                type={options.type ?? 'text'}
                value={data[key] ?? ''}
                onChange={(e) => setData(key, e.target.value)}
                disabled={!editable}
            />
        </Field>
    );

    return (
        <form onSubmit={submit} className="grid gap-6">
            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                <h2 className="font-semibold md:col-span-2">Identitas</h2>
                {text('name', 'Nama resmi')}
                {text('short_name', 'Nama singkat')}
                {text('code', 'Kode UDD')}
                {text('region', 'Wilayah layanan', { hint: 'Contoh: Kota Baubau dan sekitarnya' })}
                {text('address', 'Alamat', { className: 'md:col-span-2' })}
                {text('city', 'Kota/Kabupaten')}
                {text('province', 'Provinsi')}
            </section>
            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                <h2 className="font-semibold md:col-span-2">Kontak & Layanan</h2>
                {text('phone', 'Telepon kantor', { type: 'tel' })}
                {text('emergency_phone', 'Telepon darurat 24 jam', { type: 'tel', hint: 'Dipakai pada tombol "Darurat Darah" di landing page.' })}
                {text('whatsapp', 'WhatsApp resmi', { type: 'tel', hint: 'Format internasional, contoh 62812xxxx.' })}
                {text('email', 'Email', { type: 'email' })}
                {text('website', 'Situs web', { type: 'url' })}
                {text('operating_hours', 'Jam layanan', { hint: 'Contoh: Senin–Sabtu 08.00–14.00 WITA' })}
                {text('map_query', 'Kata kunci/alamat peta', { hint: 'Dipakai untuk peta Google di landing page.' })}
                <Field label="Deskripsi footer landing page" htmlFor="footer_description" error={errors.footer_description} className="md:col-span-2">
                    <Textarea
                        id="footer_description"
                        value={data.footer_description ?? ''}
                        onChange={(e) => setData('footer_description', e.target.value)}
                        rows={3}
                        disabled={!editable}
                    />
                </Field>
            </section>
            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                <h2 className="font-semibold md:col-span-2">Media Sosial</h2>
                {(['instagram', 'facebook', 'tiktok', 'youtube'] as const).map((network) => (
                    <Field
                        key={network}
                        label={network.charAt(0).toUpperCase() + network.slice(1)}
                        htmlFor={`social-${network}`}
                        error={errors[`social.${network}` as keyof typeof errors]}
                    >
                        <Input
                            id={`social-${network}`}
                            type="url"
                            placeholder="https://"
                            value={data.social[network] ?? ''}
                            onChange={(e) => setData('social', { ...data.social, [network]: e.target.value })}
                            disabled={!editable}
                        />
                    </Field>
                ))}
            </section>
            {editable && (
                <div className="flex justify-end">
                    <Button type="submit" disabled={processing || !isDirty}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Profil
                    </Button>
                </div>
            )}
        </form>
    );
}

function AssetList({ assets, editable }: { assets: Asset[]; editable: boolean }) {
    const [deleting, setDeleting] = useState<Asset | null>(null);

    return (
        <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {assets.map((asset) => (
                    <AssetCard key={asset.name} asset={asset} editable={editable} onDelete={() => setDeleting(asset)} />
                ))}
            </div>
            <p className="text-muted-foreground text-sm">
                Aset identitas bersifat publik (tampil di website dan dokumen). Tanda tangan dan stempel pejabat diatur di menu Pejabat Penandatangan
                dan disimpan privat.
            </p>
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus ${deleting?.label.toLowerCase()}?`}
                confirmLabel="Hapus"
                destructive
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.general.assets.delete', deleting.name), { preserveScroll: true, onFinish: () => setDeleting(null) })
                }
            />
        </>
    );
}

function AssetCard({ asset, editable, onDelete }: { asset: Asset; editable: boolean; onDelete: () => void }) {
    const input = useRef<HTMLInputElement>(null);
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    const upload = (file: File | undefined) => {
        if (!file) {
            return;
        }

        router.post(
            route('settings.general.assets.upload', asset.name),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setError(undefined),
                onError: (errors) => setError(errors.file),
            },
        );
    };

    return (
        <div className="grid gap-3 rounded-xl border p-4">
            <div className="flex items-center justify-between">
                <p className="font-medium">{asset.label}</p>
                <span className="text-muted-foreground text-xs">
                    {asset.accept.replaceAll('.', '').toUpperCase()} · maks {asset.max_kb} KB
                </span>
            </div>
            <div className="bg-muted/40 flex aspect-video items-center justify-center overflow-hidden rounded-lg border border-dashed">
                {asset.url ? (
                    <img src={asset.url} alt={asset.label} className="max-h-full max-w-full object-contain p-2" />
                ) : (
                    <span className="text-muted-foreground text-sm">Belum diunggah</span>
                )}
            </div>
            <InputError message={error} />
            {editable && (
                <div className="flex gap-2">
                    <input
                        ref={input}
                        type="file"
                        accept={asset.accept}
                        className="sr-only"
                        onChange={(e) => upload(e.target.files?.[0])}
                        aria-label={`Unggah ${asset.label}`}
                    />
                    <Button type="button" variant="outline" className="flex-1" onClick={() => input.current?.click()} disabled={processing}>
                        {processing ? <LoaderCircle className="animate-spin" /> : <ImageUp />}
                        {asset.url ? 'Ganti' : 'Unggah'}
                    </Button>
                    {asset.url && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="text-destructive"
                            onClick={onDelete}
                            aria-label={`Hapus ${asset.label}`}
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

function SystemForm({
    system,
    table,
    options,
    editable,
}: {
    system: Props['system'];
    table: Props['table'];
    options: Props['options'];
    editable: boolean;
}) {
    const { data, setData, put, processing, errors, isDirty } = useForm({ ...system, ...table });
    const timezoneChanged = data.timezone !== system.timezone;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.general.system'), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-6">
            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-3">
                <h2 className="font-semibold md:col-span-3">Zona Waktu, Format & Bahasa</h2>
                <Field label="Zona waktu" htmlFor="timezone" error={errors.timezone}>
                    <NativeSelect id="timezone" value={data.timezone} onChange={(e) => setData('timezone', e.target.value)} disabled={!editable}>
                        {options.timezones.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Format tanggal" htmlFor="date_format" error={errors.date_format}>
                    <NativeSelect
                        id="date_format"
                        value={data.date_format}
                        onChange={(e) => setData('date_format', e.target.value)}
                        disabled={!editable}
                    >
                        {options.date_formats.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Bahasa pesan sistem" htmlFor="locale" error={errors.locale} hint="Antarmuka tetap Bahasa Indonesia.">
                    <NativeSelect id="locale" value={data.locale} onChange={(e) => setData('locale', e.target.value)} disabled={!editable}>
                        {options.locales.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                {timezoneChanged && (
                    <p className="flex gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 md:col-span-3 dark:bg-amber-950 dark:text-amber-200">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        Waktu tersimpan mengikuti zona waktu sistem. Ubah zona waktu hanya sebelum data operasional (absensi, stok, distribusi) mulai
                        dicatat.
                    </p>
                )}
            </section>

            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-2">
                <h2 className="font-semibold md:col-span-2">Identitas Laporan & Dokumen</h2>
                <Field
                    label="Judul kop laporan"
                    htmlFor="report_header_title"
                    error={errors.report_header_title}
                    hint="Kosongkan untuk memakai nama resmi UDD."
                >
                    <Input
                        id="report_header_title"
                        value={data.report_header_title}
                        onChange={(e) => setData('report_header_title', e.target.value)}
                        disabled={!editable}
                    />
                </Field>
                <Field label="Teks kaki laporan" htmlFor="report_footer_text" error={errors.report_footer_text}>
                    <Input
                        id="report_footer_text"
                        value={data.report_footer_text}
                        onChange={(e) => setData('report_footer_text', e.target.value)}
                        disabled={!editable}
                    />
                </Field>
                <label className="flex items-center gap-3 text-sm">
                    <Checkbox
                        checked={data.report_show_logo}
                        onCheckedChange={(checked) => setData('report_show_logo', checked === true)}
                        disabled={!editable}
                    />
                    Tampilkan logo pada laporan
                </label>
            </section>

            <section className="grid gap-6 rounded-xl border p-6 md:grid-cols-3">
                <div className="md:col-span-3">
                    <h2 className="font-semibold">Tabel (Show Entries)</h2>
                    <p className="text-muted-foreground text-sm">
                        Berlaku untuk semua tabel. Pengguna dapat memilih bawaan pribadi di Pengaturan Akun → Tampilan.
                    </p>
                </div>
                <fieldset className="grid gap-2 md:col-span-3">
                    <legend className="mb-1 text-sm font-medium">Pilihan jumlah baris</legend>
                    <div className="flex flex-wrap gap-3">
                        {options.per_page.map((value) => (
                            <label key={value} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm">
                                <Checkbox
                                    checked={data.per_page_options.includes(value)}
                                    disabled={!editable}
                                    onCheckedChange={(checked) =>
                                        setData(
                                            'per_page_options',
                                            checked === true
                                                ? [...data.per_page_options, value].sort((a, b) => a - b)
                                                : data.per_page_options.filter((item) => item !== value),
                                        )
                                    }
                                />
                                {value}
                            </label>
                        ))}
                    </div>
                    <InputError message={errors.per_page_options} />
                </fieldset>
                <Field label="Jumlah baris bawaan" htmlFor="default_per_page" error={errors.default_per_page}>
                    <NativeSelect
                        id="default_per_page"
                        value={data.default_per_page}
                        onChange={(e) => setData('default_per_page', Number(e.target.value))}
                        disabled={!editable}
                    >
                        {data.per_page_options.map((value) => (
                            <option key={value} value={value}>
                                {value}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    label="Batas aman opsi Semua"
                    htmlFor="max_rows"
                    error={errors.max_rows}
                    hint="Jumlah baris maksimum saat pengguna memilih Semua."
                >
                    <Input
                        id="max_rows"
                        type="number"
                        min={100}
                        max={2000}
                        value={data.max_rows}
                        onChange={(e) => setData('max_rows', Number(e.target.value))}
                        disabled={!editable || !data.allow_all}
                    />
                </Field>
                <label className="flex items-center gap-3 self-end pb-2 text-sm">
                    <Checkbox checked={data.allow_all} onCheckedChange={(checked) => setData('allow_all', checked === true)} disabled={!editable} />
                    Izinkan opsi “Semua”
                </label>
            </section>

            {editable && (
                <div className="flex justify-end">
                    <Button type="submit" disabled={processing || !isDirty}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Simpan Pengaturan
                    </Button>
                </div>
            )}
        </form>
    );
}
