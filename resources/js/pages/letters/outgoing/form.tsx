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
    category_id: number | null;
    subject: string;
    recipient: string;
    recipient_address: string | null;
    basis: string | null;
    body: string;
    attachment_note: string | null;
    carbon_copy: string | null;
    confidentiality: string;
    signatory_id: number | null;
    version: number;
};

interface Props {
    letter: Letter | null;
    options: LetterOptions;
    previews: Record<string, string>;
}

export default function OutgoingForm({ letter, options, previews }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Surat Keluar', href: '/letters/outgoing' },
        { title: letter ? `Draf #${letter.id}` : 'Buat surat', href: letter ? `/letters/outgoing/${letter.id}/edit` : '/letters/outgoing/create' },
    ];
    const { data, setData, post, put, processing, errors } = useForm({
        category_id: letter?.category_id ? String(letter.category_id) : '',
        subject: letter?.subject ?? '',
        recipient: letter?.recipient ?? '',
        recipient_address: letter?.recipient_address ?? '',
        basis: letter?.basis ?? '',
        body: letter?.body ?? '',
        attachment_note: letter?.attachment_note ?? '',
        carbon_copy: letter?.carbon_copy ?? '',
        confidentiality: letter?.confidentiality ?? 'normal',
        signatory_id: letter?.signatory_id ? String(letter.signatory_id) : '',
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (letter) {
            put(route('letters.outgoing.update', letter.id));
        } else {
            post(route('letters.outgoing.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={letter ? `Ubah draf #${letter.id}` : 'Buat Surat Keluar'} />
            <form onSubmit={submit} className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={letter ? `Ubah draf #${letter.id} (versi ${letter.version})` : 'Buat Surat Keluar'}
                    description="Setiap penyimpanan draf tercatat sebagai versi. Nomor final diberikan saat surat disetujui."
                />
                <section className="grid gap-4 rounded-xl border p-5 md:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="category_id">Jenis/keperluan surat *</Label>
                        <NativeSelect id="category_id" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)}>
                            <option value="">Pilih…</option>
                            {options.categories.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.code} — {item.name}
                                    {item.restricted ? ' (akses terbatas)' : ''}
                                </option>
                            ))}
                        </NativeSelect>
                        {data.category_id && previews[data.category_id] && (
                            <p className="text-muted-foreground text-xs">
                                Perkiraan nomor: <span className="font-mono">{previews[data.category_id]}</span> (final saat terbit)
                            </p>
                        )}
                        <InputError message={errors.category_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="confidentiality">Sifat kerahasiaan *</Label>
                        <NativeSelect id="confidentiality" value={data.confidentiality} onChange={(e) => setData('confidentiality', e.target.value)}>
                            {Object.entries(options.confidentiality).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="subject">Perihal *</Label>
                        <Input id="subject" value={data.subject} onChange={(e) => setData('subject', e.target.value)} />
                        <InputError message={errors.subject} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="recipient">Kepada *</Label>
                        <Input
                            id="recipient"
                            value={data.recipient}
                            onChange={(e) => setData('recipient', e.target.value)}
                            placeholder="Yth. Kepala Dinas …"
                        />
                        <InputError message={errors.recipient} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="attachment_note">Lampiran</Label>
                        <Input
                            id="attachment_note"
                            value={data.attachment_note}
                            onChange={(e) => setData('attachment_note', e.target.value)}
                            placeholder="1 (satu) berkas"
                        />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="recipient_address">Alamat tujuan</Label>
                        <Textarea
                            id="recipient_address"
                            rows={2}
                            value={data.recipient_address}
                            onChange={(e) => setData('recipient_address', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="basis">Dasar</Label>
                        <Textarea id="basis" rows={2} value={data.basis} onChange={(e) => setData('basis', e.target.value)} />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="body">Isi surat *</Label>
                        <Textarea
                            id="body"
                            rows={14}
                            value={data.body}
                            onChange={(e) => setData('body', e.target.value)}
                            className="font-serif leading-relaxed"
                        />
                        <p className="text-muted-foreground text-xs">Pisahkan paragraf dengan baris kosong.</p>
                        <InputError message={errors.body} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="signatory_id">Penandatangan</Label>
                        <NativeSelect id="signatory_id" value={data.signatory_id} onChange={(e) => setData('signatory_id', e.target.value)}>
                            <option value="">Pilih (wajib sebelum terbit)…</option>
                            {(options.signatories ?? []).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                        {(options.signatories ?? []).length === 0 && (
                            <p className="text-muted-foreground text-xs">Belum ada penandatangan untuk surat keluar (Pengaturan → Penandatangan).</p>
                        )}
                        <InputError message={errors.signatory_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="carbon_copy">Tembusan</Label>
                        <Textarea
                            id="carbon_copy"
                            rows={2}
                            value={data.carbon_copy}
                            onChange={(e) => setData('carbon_copy', e.target.value)}
                            placeholder="Satu per baris"
                        />
                    </div>
                    <InputError message={errorFor('letter')} />
                </section>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan draf
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <Link href={letter ? route('letters.outgoing.show', letter.id) : route('letters.outgoing.index')}>Batal</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
