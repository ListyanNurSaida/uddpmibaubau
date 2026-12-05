import InputError from '@/components/input-error';
import { type LetterOptions } from '@/components/letters/letter-ui';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import Textarea from '@/components/shared/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Save } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Letter = {
    id: number;
    agenda_number: string;
    received_at: string;
    original_number: string | null;
    original_date: string | null;
    sender: string;
    subject: string;
    category_id: number | null;
    urgency: string;
    confidentiality: string;
    channel: string;
    summary: string | null;
};

interface Props {
    letter: Letter | null;
    options: LetterOptions;
}

function nowLocal(): string {
    const date = new Date();
    date.setMinutes(date.getMinutes() - date.getTimezoneOffset());

    return date.toISOString().slice(0, 16);
}

export default function IncomingForm({ letter, options }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Surat Masuk', href: '/letters/incoming' },
        { title: letter ? letter.agenda_number : 'Registrasi', href: letter ? `/letters/incoming/${letter.id}/edit` : '/letters/incoming/create' },
    ];
    const { data, setData, post, put, processing, errors } = useForm({
        received_at: letter?.received_at ?? nowLocal(),
        original_number: letter?.original_number ?? '',
        original_date: letter?.original_date ?? '',
        sender: letter?.sender ?? '',
        subject: letter?.subject ?? '',
        category_id: letter?.category_id ? String(letter.category_id) : '',
        urgency: letter?.urgency ?? 'normal',
        confidentiality: letter?.confidentiality ?? 'normal',
        channel: letter?.channel ?? 'physical',
        summary: letter?.summary ?? '',
        files: [] as File[],
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (letter) {
            put(route('letters.incoming.update', letter.id));
        } else {
            post(route('letters.incoming.store'), { forceFormData: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={letter ? `Ubah ${letter.agenda_number}` : 'Registrasi Surat Masuk'} />
            <form onSubmit={submit} className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={letter ? `Ubah ${letter.agenda_number}` : 'Registrasi Surat Masuk'}
                    description="Nomor agenda dibuat otomatis saat disimpan dan tidak dapat diubah."
                />
                <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="received_at">Diterima pada *</Label>
                        <Input
                            id="received_at"
                            type="datetime-local"
                            value={data.received_at}
                            onChange={(e) => setData('received_at', e.target.value)}
                        />
                        <InputError message={errors.received_at} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="channel">Diterima melalui *</Label>
                        <NativeSelect id="channel" value={data.channel} onChange={(e) => setData('channel', e.target.value)}>
                            {Object.entries(options.channels).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="original_number">Nomor surat (dari pengirim)</Label>
                        <Input id="original_number" value={data.original_number} onChange={(e) => setData('original_number', e.target.value)} />
                        <InputError message={errors.original_number} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="original_date">Tanggal surat</Label>
                        <Input id="original_date" type="date" value={data.original_date} onChange={(e) => setData('original_date', e.target.value)} />
                        <InputError message={errors.original_date} />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="sender">Pengirim *</Label>
                        <Input id="sender" value={data.sender} onChange={(e) => setData('sender', e.target.value)} />
                        <InputError message={errors.sender} />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="subject">Perihal *</Label>
                        <Input id="subject" value={data.subject} onChange={(e) => setData('subject', e.target.value)} />
                        <InputError message={errors.subject} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="category_id">Jenis/klasifikasi</Label>
                        <NativeSelect id="category_id" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)}>
                            <option value="">—</option>
                            {options.categories.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.code} — {item.name}
                                    {item.restricted ? ' (akses terbatas)' : ''}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.category_id} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="urgency">Sifat *</Label>
                            <NativeSelect id="urgency" value={data.urgency} onChange={(e) => setData('urgency', e.target.value)}>
                                {Object.entries(options.urgencies).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="confidentiality">Kerahasiaan *</Label>
                            <NativeSelect
                                id="confidentiality"
                                value={data.confidentiality}
                                onChange={(e) => setData('confidentiality', e.target.value)}
                            >
                                {Object.entries(options.confidentiality).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="summary">Ringkasan isi</Label>
                        <Textarea id="summary" rows={3} value={data.summary} onChange={(e) => setData('summary', e.target.value)} />
                        <InputError message={errors.summary} />
                    </div>
                    {!letter && (
                        <div className="grid gap-1.5 md:col-span-2">
                            <Label htmlFor="files">Pindaian surat (PDF/JPG/PNG, maks. 10 berkas, 10 MB)</Label>
                            <Input
                                id="files"
                                type="file"
                                multiple
                                accept=".pdf,image/png,image/jpeg"
                                onChange={(e) => setData('files', Array.from(e.target.files ?? []))}
                            />
                            <InputError message={errors.files ?? errorFor('files.0')} />
                        </div>
                    )}
                    <InputError message={errorFor('letter')} />
                </section>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? <LoaderCircle className="animate-spin" /> : <Save />} {letter ? 'Simpan perubahan' : 'Registrasi'}
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <Link href={letter ? route('letters.incoming.show', letter.id) : route('letters.incoming.index')}>Batal</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
