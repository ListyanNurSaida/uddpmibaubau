import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { ExternalLink, LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Content = {
    about: string;
    vision: string;
    mission: string;
    services: string;
    requirements: string;
    preparation: string;
    seo_meta_title: string;
    seo_meta_description: string;
    seo_meta_keywords: string;
    banner_enabled: boolean;
    banner_text: string;
    banner_url: string;
    [key: string]: string | boolean;
};

interface Props {
    content: Content;
    can: { update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Konten Website & SEO', href: '/settings/website' }];

const fields: Array<{
    key: 'about' | 'mission' | 'services' | 'requirements' | 'preparation';
    label: string;
    hint: string;
    rows: number;
    page?: string;
}> = [
    { key: 'about', label: 'Profil singkat', hint: 'Paragraf dipisahkan baris kosong. Kosong = memakai deskripsi footer.', rows: 6, page: '/profil' },
    { key: 'mission', label: 'Misi', hint: 'Satu misi per baris. Kosong = bagian misi disembunyikan.', rows: 4, page: '/profil' },
    { key: 'services', label: 'Layanan', hint: 'Satu layanan per baris, format: Judul | deskripsi singkat.', rows: 6, page: '/layanan' },
    {
        key: 'requirements',
        label: 'Persyaratan donor',
        hint: 'Satu butir per baris, sesuai SOP UDD yang berlaku. Kosong = halaman menampilkan arahan untuk menghubungi petugas.',
        rows: 6,
        page: '/syarat-donor',
    },
    { key: 'preparation', label: 'Persiapan sebelum donor', hint: 'Satu butir per baris.', rows: 5, page: '/syarat-donor' },
];

export default function WebsiteContent({ content, can }: Props) {
    const { data, setData, put, processing, errors } = useForm<Content>(content);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.website.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Konten Website" />
            <form onSubmit={submit} className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Konten Website Publik"
                    description="Teks halaman Profil, Layanan, dan Syarat Donor. Identitas, alamat, dan kontak diatur di Pengaturan Umum."
                    actions={
                        <Button variant="outline" asChild>
                            <a href="/profil" target="_blank" rel="noopener">
                                <ExternalLink /> Lihat website
                            </a>
                        </Button>
                    }
                />
                <fieldset disabled={!can.update} className="grid gap-5 rounded-xl border p-5">
                    <div className="grid gap-1.5">
                        <Label htmlFor="vision">Visi</Label>
                        <Input id="vision" value={data.vision} onChange={(e) => setData('vision', e.target.value)} />
                        <InputError message={errors.vision} />
                    </div>
                    {fields.map((field) => (
                        <div key={field.key} className="grid gap-1.5">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor={field.key}>{field.label}</Label>
                                {field.page && (
                                    <a href={field.page} target="_blank" rel="noopener" className="text-muted-foreground text-xs hover:underline">
                                        {field.page}
                                    </a>
                                )}
                            </div>
                            <Textarea id={field.key} rows={field.rows} value={data[field.key]} onChange={(e) => setData(field.key, e.target.value)} />
                            <p className="text-muted-foreground text-xs">{field.hint}</p>
                            <InputError message={errors[field.key]} />
                        </div>
                    ))}
                </fieldset>
                <fieldset disabled={!can.update} className="grid gap-5 rounded-xl border p-5">
                    <h2 className="font-semibold">SEO &amp; Banner Landing Page</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="seo_meta_title">Judul SEO Halaman Beranda</Label>
                            <Input
                                id="seo_meta_title"
                                value={data.seo_meta_title}
                                onChange={(e) => setData('seo_meta_title', e.target.value)}
                                placeholder="Kosongkan untuk judul bawaan sistem"
                            />
                            <InputError message={errors.seo_meta_title} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="seo_meta_keywords">Kata Kunci SEO</Label>
                            <Input
                                id="seo_meta_keywords"
                                value={data.seo_meta_keywords}
                                onChange={(e) => setData('seo_meta_keywords', e.target.value)}
                            />
                            <InputError message={errors.seo_meta_keywords} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="seo_meta_description">Deskripsi Meta SEO</Label>
                        <Textarea
                            id="seo_meta_description"
                            rows={2}
                            value={data.seo_meta_description}
                            onChange={(e) => setData('seo_meta_description', e.target.value)}
                        />
                        <InputError message={errors.seo_meta_description} />
                    </div>
                    <div className="grid gap-3 border-t pt-3">
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <Checkbox checked={data.banner_enabled} onCheckedChange={(checked) => setData('banner_enabled', Boolean(checked))} />
                            Tampilkan banner informasi di bagian atas landing page
                        </label>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="banner_text">Teks Banner</Label>
                                <Input
                                    id="banner_text"
                                    value={data.banner_text}
                                    onChange={(e) => setData('banner_text', e.target.value)}
                                    placeholder="Contoh: Pelayanan donor darah dibuka setiap hari pukul 08.00–20.00 WITA"
                                />
                                <InputError message={errors.banner_text} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="banner_url">Tautan Aksi Banner (opsional)</Label>
                                <Input
                                    id="banner_url"
                                    value={data.banner_url}
                                    onChange={(e) => setData('banner_url', e.target.value)}
                                    placeholder="/jadwal-donor"
                                />
                                <InputError message={errors.banner_url} />
                            </div>
                        </div>
                    </div>
                </fieldset>
                {can.update && (
                    <Button type="submit" disabled={processing} className="self-start">
                        {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
                    </Button>
                )}
            </form>
        </AppLayout>
    );
}
