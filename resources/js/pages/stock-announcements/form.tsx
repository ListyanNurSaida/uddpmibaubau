import InputError from '@/components/input-error';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Info, LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler } from 'react';

type AnnouncementData = {
    id: number;
    code: string;
    title: string;
    blood_groups: string[];
    component_type_ids: number[];
    target_bags: number | null;
    message: string;
    voluntary_call: string;
    location: string;
    include_schedules: boolean;
    schedule_ids: number[];
    official_contact_label: string | null;
    official_contact_phone: string | null;
    official_contact_whatsapp: string | null;
    starts_at: string;
    ends_at: string;
    auto_deactivate_when_fulfilled: boolean;
};

type FormFields = {
    title: string;
    blood_groups: string[];
    component_type_ids: number[];
    target_bags: string;
    message: string;
    voluntary_call: string;
    location: string;
    include_schedules: boolean;
    schedule_ids: number[];
    official_contact_label: string;
    official_contact_phone: string;
    official_contact_whatsapp: string;
    starts_at: string;
    ends_at: string;
    auto_deactivate_when_fulfilled: boolean;
    [key: string]: string | number | boolean | string[] | number[] | undefined;
};

interface Props {
    announcement: AnnouncementData | null;
    defaults: {
        title: string;
        voluntary_call: string;
        location: string;
        official_contact_label: string | null;
        official_contact_phone: string | null;
        official_contact_whatsapp: string | null;
        starts_at: string;
        ends_at: string;
    } | null;
    options: {
        title_presets: string[];
        blood_groups: string[];
        components: Array<{ id: number; code: string; name: string }>;
        schedules: Array<{ id: number; label: string }>;
    };
}

export default function StockAnnouncementForm({ announcement, defaults, options }: Props) {
    const isEdit = announcement !== null;

    const { data, setData, post, put, processing, errors } = useForm<FormFields>({
        title: announcement?.title ?? defaults?.title ?? 'Informasi Ketersediaan dan Kebutuhan Stok Darah',
        blood_groups: announcement?.blood_groups ?? ['O+'],
        component_type_ids: announcement?.component_type_ids ?? [],
        target_bags: announcement?.target_bags ? String(announcement.target_bags) : '',
        message: announcement?.message ?? '',
        voluntary_call: announcement?.voluntary_call ?? defaults?.voluntary_call ?? '',
        location: announcement?.location ?? defaults?.location ?? '',
        include_schedules: announcement?.include_schedules ?? true,
        schedule_ids: announcement?.schedule_ids ?? [],
        official_contact_label: announcement?.official_contact_label ?? defaults?.official_contact_label ?? '',
        official_contact_phone: announcement?.official_contact_phone ?? defaults?.official_contact_phone ?? '',
        official_contact_whatsapp: announcement?.official_contact_whatsapp ?? defaults?.official_contact_whatsapp ?? '',
        starts_at: announcement?.starts_at ?? defaults?.starts_at ?? '',
        ends_at: announcement?.ends_at ?? defaults?.ends_at ?? '',
        auto_deactivate_when_fulfilled: announcement?.auto_deactivate_when_fulfilled ?? false,
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pengumuman Kebutuhan Stok', href: '/stock/announcements' },
        {
            title: isEdit ? announcement.code : 'Buat Pengumuman',
            href: isEdit ? `/stock/announcements/${announcement.id}` : '/stock/announcements/create',
        },
    ];

    const toggleString = (field: 'blood_groups', val: string) => {
        const list = data[field];
        setData(field, list.includes(val) ? list.filter((item) => item !== val) : [...list, val]);
    };

    const toggleNumber = (field: 'component_type_ids' | 'schedule_ids', val: number) => {
        const list = data[field];
        setData(field, list.includes(val) ? list.filter((item) => item !== val) : [...list, val]);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (isEdit) {
            put(route('stock.announcements.update', announcement.id));
        } else {
            post(route('stock.announcements.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? `Ubah ${announcement.code}` : 'Buat Pengumuman Kebutuhan Stok'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={isEdit ? `Ubah Pengumuman ${announcement.code}` : 'Buat Pengumuman Kebutuhan Stok'}
                    description="Susun informasi kebutuhan stok dengan bahasa informatif, transparan, dan mengajak partisipasi sukarela. Tayang setelah disetujui pejabat berwenang."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('stock.announcements.index')}>
                                <ArrowLeft /> Kembali
                            </Link>
                        </Button>
                    }
                />

                <Alert>
                    <Info className="size-4" />
                    <AlertTitle>Pedoman Gaya Bahasa Profesional PMI</AlertTitle>
                    <AlertDescription>
                        Gunakan bahasa yang jelas, objektif, dan mengajak partisipasi donor secara sukarela. Sistem menolak kalimat yang bernada
                        memohon atau menekan masyarakat.
                    </AlertDescription>
                </Alert>

                <form onSubmit={submit} className="grid max-w-4xl gap-6">
                    <section className="grid gap-4 rounded-xl border p-5">
                        <div className="grid gap-2">
                            <Label htmlFor="sa-title">Judul Pengumuman *</Label>
                            <Input id="sa-title" value={data.title} onChange={(e) => setData('title', e.target.value)} required />
                            <div className="flex flex-wrap gap-1.5">
                                {options.title_presets.map((preset) => (
                                    <Button key={preset} type="button" size="sm" variant="outline" onClick={() => setData('title', preset)}>
                                        {preset}
                                    </Button>
                                ))}
                            </div>
                            <InputError message={errors.title} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Golongan Darah yang Membutuhkan Peningkatan Stok *</Label>
                            <div className="flex flex-wrap gap-3">
                                {options.blood_groups.map((bg) => (
                                    <label key={bg} className="flex items-center gap-2 text-sm font-medium">
                                        <Checkbox checked={data.blood_groups.includes(bg)} onCheckedChange={() => toggleString('blood_groups', bg)} />
                                        {bg}
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors.blood_groups} />
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="grid gap-2">
                                <Label>Komponen Darah (opsional)</Label>
                                <div className="flex flex-wrap gap-3">
                                    {options.components.map((comp) => (
                                        <label key={comp.id} className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={data.component_type_ids.includes(comp.id)}
                                                onCheckedChange={() => toggleNumber('component_type_ids', comp.id)}
                                            />
                                            {comp.code} — {comp.name}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.component_type_ids} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="sa-target">Target Minimal Kantong Rilis (opsional)</Label>
                                <Input
                                    id="sa-target"
                                    type="number"
                                    min={1}
                                    value={data.target_bags}
                                    onChange={(e) => setData('target_bags', e.target.value)}
                                    placeholder="Kosongkan untuk memakai ambang batas sistem"
                                />
                                <InputError message={errors.target_bags} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="sa-message">Pesan Informasi Ketersediaan &amp; Kebutuhan *</Label>
                            <Textarea
                                id="sa-message"
                                rows={4}
                                value={data.message}
                                onChange={(e) => setData('message', e.target.value)}
                                placeholder="Contoh: Saat ini stok komponen PRC golongan O+ dan AB+ berada di bawah kebutuhan mingguan rumah sakit wilayah Baubau..."
                                required
                            />
                            <InputError message={errors.message} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="sa-call">Ajakan Donor Sukarela *</Label>
                            <Textarea
                                id="sa-call"
                                rows={3}
                                value={data.voluntary_call}
                                onChange={(e) => setData('voluntary_call', e.target.value)}
                                required
                            />
                            <InputError message={errors.voluntary_call} />
                        </div>
                    </section>

                    <section className="grid gap-4 rounded-xl border p-5">
                        <h2 className="font-semibold">Jadwal Tayang, Lokasi &amp; Kontak Resmi</h2>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="sa-start">Mulai Tayang *</Label>
                                <Input
                                    id="sa-start"
                                    type="datetime-local"
                                    value={data.starts_at}
                                    onChange={(e) => setData('starts_at', e.target.value)}
                                    required
                                />
                                <InputError message={errors.starts_at} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="sa-end">Berakhir Tayang (otomatis nonaktif) *</Label>
                                <Input
                                    id="sa-end"
                                    type="datetime-local"
                                    value={data.ends_at}
                                    onChange={(e) => setData('ends_at', e.target.value)}
                                    required
                                />
                                <InputError message={errors.ends_at} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="sa-location">Lokasi Pelayanan Donor / UDD *</Label>
                            <Input id="sa-location" value={data.location} onChange={(e) => setData('location', e.target.value)} required />
                            <InputError message={errors.location} />
                        </div>

                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="sa-clabel">Label Kontak Resmi</Label>
                                <Input
                                    id="sa-clabel"
                                    value={data.official_contact_label}
                                    onChange={(e) => setData('official_contact_label', e.target.value)}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="sa-cphone">Telepon Resmi</Label>
                                <Input
                                    id="sa-cphone"
                                    value={data.official_contact_phone}
                                    onChange={(e) => setData('official_contact_phone', e.target.value)}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="sa-cwa">WhatsApp Resmi</Label>
                                <Input
                                    id="sa-cwa"
                                    value={data.official_contact_whatsapp}
                                    onChange={(e) => setData('official_contact_whatsapp', e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 border-t pt-3">
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <Checkbox
                                    checked={data.include_schedules}
                                    onCheckedChange={(checked) => setData('include_schedules', Boolean(checked))}
                                />
                                Tampilkan jadwal donor resmi terdekat pada pengumuman
                            </label>

                            {data.include_schedules && options.schedules.length > 0 && (
                                <div className="grid gap-2 pl-6">
                                    <span className="text-muted-foreground text-xs">
                                        Pilih jadwal tertentu (kosongkan untuk menampilkan 2 jadwal terdekat otomatis):
                                    </span>
                                    <div className="grid gap-1.5">
                                        {options.schedules.map((sch) => (
                                            <label key={sch.id} className="flex items-center gap-2 text-xs">
                                                <Checkbox
                                                    checked={data.schedule_ids.includes(sch.id)}
                                                    onCheckedChange={() => toggleNumber('schedule_ids', sch.id)}
                                                />
                                                {sch.label}
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={data.auto_deactivate_when_fulfilled}
                                    onCheckedChange={(checked) => setData('auto_deactivate_when_fulfilled', Boolean(checked))}
                                />
                                Nonaktifkan otomatis begitu kebutuhan stok terpenuhi (bila tidak dicentang, sistem menandai "Perlu Tinjau" terlebih
                                dahulu)
                            </label>
                        </div>
                    </section>

                    <div className="flex gap-2">
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Save />}
                            Simpan Draf
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <Link href={route('stock.announcements.index')}>Batal</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
