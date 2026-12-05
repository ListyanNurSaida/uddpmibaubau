import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import { type FormEvent } from 'react';

interface Props {
    activity: {
        id: number;
        title: string;
        category_id: string;
        target_period_id: string;
        target_id: string;
        responsible_employee_id: string;
        responsible_name: string;
        activity_type: string;
        is_donor_schedule: boolean;
        starts_at: string;
        ends_at: string;
        location_name: string;
        address: string;
        target_participants: string;
        actual_participants: string;
        target_bags: string;
        actual_bags: string;
        plan_summary: string;
        description: string;
        result_summary: string;
        evaluation_notes: string;
        show_on_landing: boolean;
    } | null;
    categories: Array<{ id: number; name: string }>;
    periods: Array<{ id: number; code: string; name: string }>;
    targets: Array<{ id: number; target_period_id: number; title: string }>;
    employees: Array<{ id: number; name: string }>;
    activityTypes: Record<string, string>;
}

export default function ActivityForm({ activity, categories, periods, targets, employees, activityTypes }: Props) {
    const isEdit = activity !== null;

    const form = useForm({
        title: activity?.title ?? '',
        category_id: activity?.category_id ?? '',
        target_period_id: activity?.target_period_id ?? '',
        target_id: activity?.target_id ?? '',
        responsible_employee_id: activity?.responsible_employee_id ?? '',
        responsible_name: activity?.responsible_name ?? '',
        activity_type: activity?.activity_type ?? 'donor_drive',
        is_donor_schedule: activity?.is_donor_schedule ?? false,
        starts_at: activity?.starts_at ?? '',
        ends_at: activity?.ends_at ?? '',
        location_name: activity?.location_name ?? '',
        address: activity?.address ?? '',
        target_participants: activity?.target_participants ?? '',
        actual_participants: activity?.actual_participants ?? '',
        target_bags: activity?.target_bags ?? '',
        actual_bags: activity?.actual_bags ?? '',
        plan_summary: activity?.plan_summary ?? '',
        description: activity?.description ?? '',
        result_summary: activity?.result_summary ?? '',
        evaluation_notes: activity?.evaluation_notes ?? '',
        show_on_landing: activity?.show_on_landing ?? true,
    });

    const filteredTargets = form.data.target_period_id ? targets.filter((t) => String(t.target_period_id) === form.data.target_period_id) : targets;

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (isEdit && activity) {
            form.put(route('activities.update', activity.id));
        } else {
            form.post(route('activities.store'));
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Kegiatan & Dokumentasi', href: '/activities' },
        { title: isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan', href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan'} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan Baru'}
                    description="Isi rencana, penanggung jawab, relasi target, jadwal, dan hasil pelaksanaan kegiatan."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={route('activities.index')}>
                                <ArrowLeft /> Kembali
                            </Link>
                        </Button>
                    }
                />

                <form onSubmit={submit} className="grid max-w-4xl gap-5 rounded-xl border p-5">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-1.5 md:col-span-2">
                            <Label htmlFor="title">Judul Kegiatan</Label>
                            <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                            {form.errors.title && <p className="text-destructive text-xs">{form.errors.title}</p>}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="activity_type">Jenis Kegiatan</Label>
                            <NativeSelect
                                id="activity_type"
                                value={form.data.activity_type}
                                onChange={(e) => form.setData('activity_type', e.target.value)}
                            >
                                {Object.entries(activityTypes).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="category_id">Kategori Kegiatan (Master Data)</Label>
                            <NativeSelect
                                id="category_id"
                                value={form.data.category_id}
                                onChange={(e) => form.setData('category_id', e.target.value)}
                            >
                                <option value="">Pilih kategori…</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="starts_at">Waktu Mulai</Label>
                            <Input
                                id="starts_at"
                                type="datetime-local"
                                value={form.data.starts_at}
                                onChange={(e) => form.setData('starts_at', e.target.value)}
                                required
                            />
                            {form.errors.starts_at && <p className="text-destructive text-xs">{form.errors.starts_at}</p>}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="ends_at">Waktu Selesai</Label>
                            <Input
                                id="ends_at"
                                type="datetime-local"
                                value={form.data.ends_at}
                                onChange={(e) => form.setData('ends_at', e.target.value)}
                                required
                            />
                            {form.errors.ends_at && <p className="text-destructive text-xs">{form.errors.ends_at}</p>}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="location_name">Nama Lokasi</Label>
                            <Input
                                id="location_name"
                                value={form.data.location_name}
                                onChange={(e) => form.setData('location_name', e.target.value)}
                                required
                            />
                            {form.errors.location_name && <p className="text-destructive text-xs">{form.errors.location_name}</p>}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="address">Alamat Lengkap (opsional)</Label>
                            <Input id="address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="responsible_employee_id">Penanggung Jawab (Pegawai)</Label>
                            <NativeSelect
                                id="responsible_employee_id"
                                value={form.data.responsible_employee_id}
                                onChange={(e) => form.setData('responsible_employee_id', e.target.value)}
                            >
                                <option value="">Pilih pegawai…</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="responsible_name">Atau Nama Penanggung Jawab</Label>
                            <Input
                                id="responsible_name"
                                value={form.data.responsible_name}
                                onChange={(e) => form.setData('responsible_name', e.target.value)}
                                placeholder="Jika bukan pegawai internal"
                            />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="target_period_id">Hubungkan ke Periode Target</Label>
                            <NativeSelect
                                id="target_period_id"
                                value={form.data.target_period_id}
                                onChange={(e) => form.setData('target_period_id', e.target.value)}
                            >
                                <option value="">Tidak dihubungkan</option>
                                {periods.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="target_id">Target Indikator Terkait (opsional)</Label>
                            <NativeSelect id="target_id" value={form.data.target_id} onChange={(e) => form.setData('target_id', e.target.value)}>
                                <option value="">Pilih target…</option>
                                {filteredTargets.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.title}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </div>

                    <div className="grid gap-4 md:grid-cols-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="target_participants">Target Peserta</Label>
                            <Input
                                id="target_participants"
                                type="number"
                                min="0"
                                value={form.data.target_participants}
                                onChange={(e) => form.setData('target_participants', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="actual_participants">Realisasi Peserta</Label>
                            <Input
                                id="actual_participants"
                                type="number"
                                min="0"
                                value={form.data.actual_participants}
                                onChange={(e) => form.setData('actual_participants', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="target_bags">Target Kantong</Label>
                            <Input
                                id="target_bags"
                                type="number"
                                min="0"
                                value={form.data.target_bags}
                                onChange={(e) => form.setData('target_bags', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="actual_bags">Realisasi Kantong</Label>
                            <Input
                                id="actual_bags"
                                type="number"
                                min="0"
                                value={form.data.actual_bags}
                                onChange={(e) => form.setData('actual_bags', e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="plan_summary">Rencana Kegiatan</Label>
                            <Textarea
                                id="plan_summary"
                                rows={3}
                                value={form.data.plan_summary}
                                onChange={(e) => form.setData('plan_summary', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="description">Deskripsi Publik / Narasi Berita</Label>
                            <Textarea
                                id="description"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="result_summary">Ringkasan Hasil</Label>
                            <Textarea
                                id="result_summary"
                                rows={3}
                                value={form.data.result_summary}
                                onChange={(e) => form.setData('result_summary', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="evaluation_notes">Catatan Evaluasi</Label>
                            <Textarea
                                id="evaluation_notes"
                                rows={3}
                                value={form.data.evaluation_notes}
                                onChange={(e) => form.setData('evaluation_notes', e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-6 border-t pt-4">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.show_on_landing}
                                onCheckedChange={(checked) => form.setData('show_on_landing', checked === true)}
                            />
                            Tampilkan di landing page / berita publik setelah berstatus Terbit
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_donor_schedule}
                                onCheckedChange={(checked) => form.setData('is_donor_schedule', checked === true)}
                            />
                            Masukkan ke daftar Jadwal Donor Publik (Mobil Unit / Donor Rutin)
                        </label>
                    </div>

                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" asChild>
                            <Link href={route('activities.index')}>Batal</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            <Save /> Simpan Kegiatan
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
