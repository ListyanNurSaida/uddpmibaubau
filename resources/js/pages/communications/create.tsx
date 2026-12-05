import { MessagePreview, MessageStatusBadge, renderTemplate, SimulationBadge, type MessageRow } from '@/components/communications/message-ui';
import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Send, ShieldCheck, UserPlus, UserX } from 'lucide-react';
import { useMemo, useState, type FormEventHandler } from 'react';

type Allocation = {
    id: number;
    component_number: string;
    hospital_status: string | null;
    hospital_status_label: string | null;
    hospital_status_at: string | null;
    notifiable: boolean;
};

type Contact = {
    id: number;
    name: string;
    relation: string;
    phone_masked: string;
    legal_basis: string;
    legal_basis_note: string | null;
    verification_method: string;
    verified_by: string | null;
    verified_at: string;
    active: boolean;
    revoked_reason: string | null;
};

type Template = { id: number; code: string; version: number; name: string; channel: string; body: string };

interface Props {
    request: {
        id: number;
        request_number: string;
        hospital: string;
        requester_name: string;
        requester_relation: string | null;
        requester_phone_masked: string | null;
    };
    allocations: Allocation[];
    contacts: Contact[];
    templates: Template[];
    channels: Array<{ value: string; label: string; available: boolean; simulation: boolean }>;
    messages: MessageRow[];
    variables: Record<string, string>;
    usageLabels: Record<string, string>;
    options: { legal_bases: Record<string, string>; verification_methods: Record<string, string> };
    smsMaxSegments: number;
}

export default function CommunicationCreate({
    request,
    allocations,
    contacts,
    templates,
    channels,
    messages,
    variables,
    usageLabels,
    options,
    smsMaxSegments,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Permintaan Darah', href: '/requests' },
        { title: request.request_number, href: `/requests/${request.id}` },
        { title: 'Kirim pemberitahuan', href: `/requests/${request.id}/communications` },
    ];
    const notifiable = allocations.filter((allocation) => allocation.notifiable);
    const activeContacts = contacts.filter((contact) => contact.active);
    const firstChannel = channels.find((channel) => channel.available)?.value ?? '';
    const [revoking, setRevoking] = useState<Contact | null>(null);
    const [revokeProcessing, setRevokeProcessing] = useState(false);
    const [showContactForm, setShowContactForm] = useState(activeContacts.length === 0);

    const { data, setData, post, processing, errors, transform } = useForm({
        allocation_ids: notifiable.map((allocation) => allocation.id),
        recipient_contact_id: activeContacts[0] ? String(activeContacts[0].id) : '',
        channel: firstChannel,
        message_template_id: '',
        reviewed: false as boolean,
    });
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const channelTemplates = templates.filter((template) => template.channel === 'both' || template.channel === data.channel);
    const template = channelTemplates.find((item) => String(item.id) === data.message_template_id) ?? channelTemplates[0];
    const contact = activeContacts.find((item) => String(item.id) === data.recipient_contact_id);
    const selected = notifiable.filter((allocation) => data.allocation_ids.includes(allocation.id));

    const preview = useMemo(() => {
        if (!template) {
            return '';
        }

        const allUsed = selected.length > 0 && selected.every((allocation) => allocation.hospital_status === 'used');
        const latest = selected
            .map((allocation) => allocation.hospital_status_at)
            .filter(Boolean)
            .sort()
            .at(-1);

        return renderTemplate(template.body, {
            ...variables,
            nama_penerima: contact?.name ?? '',
            status_penggunaan: usageLabels[allUsed ? 'used' : 'received'],
            tanggal_konfirmasi: latest ? formatDate(latest) : '',
        });
    }, [template, selected, contact, variables, usageLabels]);

    const ready = selected.length > 0 && contact !== undefined && template !== undefined && data.channel !== '';
    const chosenChannel = channels.find((channel) => channel.value === data.channel);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        // Template yang tampil terpilih (bawaan: template pertama untuk kanal ini).
        transform((payload) => ({ ...payload, message_template_id: template ? String(template.id) : '' }));
        post(route('communications.store', request.id), {
            preserveScroll: true,
            onSuccess: () => setData('reviewed', false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Pemberitahuan ${request.request_number}`} />
            <div className="flex max-w-5xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Kirim pemberitahuan penggunaan darah"
                    description={`${request.request_number} · ${request.hospital}. Pesan hanya informatif — tanpa diagnosis, hasil pemeriksaan, atau identitas donor.`}
                />

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">1. Kantong yang dikonfirmasi rumah sakit</h2>
                    {notifiable.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            Belum ada kantong yang dikonfirmasi diterima/digunakan oleh rumah sakit. Pemberitahuan belum dapat dikirim.
                        </p>
                    ) : (
                        <ul className="grid gap-1.5">
                            {allocations.map((allocation) => (
                                <li key={allocation.id}>
                                    <label
                                        className={cn(
                                            'flex items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                                            !allocation.notifiable && 'opacity-60',
                                        )}
                                    >
                                        <Checkbox
                                            disabled={!allocation.notifiable}
                                            checked={data.allocation_ids.includes(allocation.id)}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'allocation_ids',
                                                    checked === true
                                                        ? [...data.allocation_ids, allocation.id]
                                                        : data.allocation_ids.filter((id) => id !== allocation.id),
                                                )
                                            }
                                        />
                                        <span className="font-mono text-xs font-semibold">{allocation.component_number}</span>
                                        <span>{allocation.hospital_status_label ?? '—'}</span>
                                        {allocation.hospital_status_at && (
                                            <span className="text-muted-foreground text-xs">{formatDateTime(allocation.hospital_status_at)}</span>
                                        )}
                                        {!allocation.notifiable && (
                                            <span className="text-muted-foreground ml-auto text-xs">Belum dikonfirmasi RS</span>
                                        )}
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                    <InputError message={errors.allocation_ids} />
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">2. Kontak penerima terverifikasi</h2>
                        {!showContactForm && (
                            <Button size="sm" variant="outline" onClick={() => setShowContactForm(true)}>
                                <UserPlus /> Tambah kontak
                            </Button>
                        )}
                    </div>
                    {contacts.length > 0 && (
                        <ul className="grid gap-1.5">
                            {contacts.map((item) => (
                                <li key={item.id}>
                                    <label
                                        className={cn(
                                            'flex flex-wrap items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                                            !item.active && 'opacity-60',
                                        )}
                                    >
                                        <input
                                            type="radio"
                                            name="contact"
                                            disabled={!item.active}
                                            checked={String(item.id) === data.recipient_contact_id}
                                            onChange={() => setData('recipient_contact_id', String(item.id))}
                                        />
                                        <span className="grid">
                                            <span className="font-medium">
                                                {item.name} <span className="text-muted-foreground font-normal">({item.relation})</span>
                                            </span>
                                            <span className="text-muted-foreground text-xs">
                                                <span className="font-mono">{item.phone_masked}</span> · {item.legal_basis} ·{' '}
                                                {item.verification_method} · {item.verified_by}, {formatDateTime(item.verified_at)}
                                            </span>
                                            {!item.active && <span className="text-destructive text-xs">Dinonaktifkan: {item.revoked_reason}</span>}
                                        </span>
                                        {item.active && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="text-destructive ml-auto"
                                                onClick={() => setRevoking(item)}
                                            >
                                                <UserX /> Nonaktifkan
                                            </Button>
                                        )}
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                    <InputError message={errors.recipient_contact_id} />
                    {showContactForm && (
                        <ContactForm request={request} options={options} onDone={() => setShowContactForm(false)} canCancel={contacts.length > 0} />
                    )}
                </section>

                <form onSubmit={submit} className="grid gap-4 rounded-xl border p-5">
                    <h2 className="font-semibold">3. Kanal, template, dan pratinjau</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                        <fieldset className="grid gap-1.5">
                            <legend className="mb-1.5 text-sm font-medium">Kanal</legend>
                            <div className="flex flex-wrap gap-2">
                                {channels.map((channel) => (
                                    <label
                                        key={channel.value}
                                        className={cn(
                                            'flex items-center gap-2 rounded-lg border px-3 py-2 text-sm',
                                            !channel.available && 'opacity-50',
                                            data.channel === channel.value && 'border-primary bg-primary/5',
                                        )}
                                        title={channel.available ? undefined : 'Gateway belum dikonfigurasi/aktif'}
                                    >
                                        <input
                                            type="radio"
                                            name="channel"
                                            disabled={!channel.available}
                                            checked={data.channel === channel.value}
                                            onChange={() => setData({ ...data, channel: channel.value, message_template_id: '' })}
                                        />
                                        {channel.label}
                                        {channel.simulation && <SimulationBadge />}
                                        {!channel.available && <span className="text-muted-foreground text-xs">(belum aktif)</span>}
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors.channel} />
                        </fieldset>
                        <div className="grid gap-1.5">
                            <Label htmlFor="template">Template disetujui</Label>
                            <NativeSelect
                                id="template"
                                value={template ? String(template.id) : ''}
                                onChange={(e) => setData('message_template_id', e.target.value)}
                                disabled={channelTemplates.length === 0}
                            >
                                {channelTemplates.length === 0 && <option value="">Belum ada template disetujui untuk kanal ini</option>}
                                {channelTemplates.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.code} v{item.version} — {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.message_template_id} />
                        </div>
                    </div>

                    {template && contact && selected.length > 0 && (
                        <div className="grid gap-1.5">
                            <span className="text-sm font-medium">
                                Pratinjau untuk {contact.name} · <span className="font-mono text-xs">{contact.phone_masked}</span>
                            </span>
                            <MessagePreview text={preview} channel={data.channel} maxSegments={smsMaxSegments} />
                        </div>
                    )}

                    {chosenChannel?.simulation && (
                        <p className="text-sm text-amber-800 dark:text-amber-300">
                            Kanal ini memakai provider uji (mock): pesan hanya disimulasikan dan tidak sampai ke penerima.
                        </p>
                    )}

                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox checked={data.reviewed} onCheckedChange={(value) => setData('reviewed', value === true)} className="mt-0.5" />
                        Saya telah meninjau isi pesan, nomor tujuan, dan dasar komunikasinya.
                    </label>
                    <InputError message={errors.reviewed} />
                    <Button type="submit" disabled={processing || !ready || !data.reviewed} className="justify-self-start">
                        {processing ? <LoaderCircle className="animate-spin" /> : <Send />} Masukkan ke antrean kirim
                    </Button>
                    {errorFor('message') && <InputError message={errorFor('message')} />}
                </form>

                <section className="grid gap-2">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Riwayat pesan permintaan ini</h2>
                        <Link href={route('communications.index', { search: request.request_number })} className="text-primary text-sm underline">
                            Lihat di log
                        </Link>
                    </div>
                    {messages.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada pesan.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {messages.map((message) => (
                                <li key={message.id} className="flex flex-wrap items-center gap-2 px-4 py-2.5">
                                    <Link href={route('communications.show', message.id)} className="text-muted-foreground text-xs hover:underline">
                                        {formatDateTime(message.queued_at)}
                                    </Link>
                                    <span>{message.contact}</span>
                                    <span className="text-muted-foreground">· {message.channel_label}</span>
                                    <span className="ml-auto">
                                        <MessageStatusBadge status={message.status} label={message.status_label} simulation={message.simulation} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
            <ConfirmDialog
                open={revoking !== null}
                onOpenChange={(open) => !open && setRevoking(null)}
                title={`Nonaktifkan kontak ${revoking?.name ?? ''}?`}
                description="Gunakan bila persetujuan dicabut atau nomor tidak sah. Pesan yang masih antre ke kontak ini tidak akan dikirim."
                confirmLabel="Nonaktifkan"
                destructive
                requireReason
                processing={revokeProcessing}
                onConfirm={(reason) =>
                    revoking &&
                    router.post(
                        route('communications.contacts.revoke', revoking.id),
                        { reason: reason ?? '' },
                        {
                            preserveScroll: true,
                            onStart: () => setRevokeProcessing(true),
                            onFinish: () => setRevokeProcessing(false),
                            onSuccess: () => setRevoking(null),
                        },
                    )
                }
            />
        </AppLayout>
    );
}

function ContactForm({
    request,
    options,
    onDone,
    canCancel,
}: {
    request: Props['request'];
    options: Props['options'];
    onDone: () => void;
    canCancel: boolean;
}) {
    const { data, setData, post, processing, errors } = useForm({
        name: request.requester_name ?? '',
        relation: request.requester_relation ?? '',
        phone: '',
        legal_basis: Object.keys(options.legal_bases)[0] ?? '',
        legal_basis_note: '',
        verification_method: Object.keys(options.verification_methods)[0] ?? '',
        verified: false as boolean,
    });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                post(route('communications.contacts.store', request.id), { preserveScroll: true, onSuccess: onDone });
            }}
            className="bg-muted/40 grid gap-3 rounded-lg border p-4 md:grid-cols-2"
        >
            <div className="grid gap-1.5">
                <Label htmlFor="c-name">Nama *</Label>
                <Input id="c-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="c-relation">Hubungan dengan pasien *</Label>
                <Input id="c-relation" value={data.relation} onChange={(e) => setData('relation', e.target.value)} />
                <InputError message={errors.relation} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="c-phone">Nomor seluler *</Label>
                <Input id="c-phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} autoComplete="off" />
                {request.requester_phone_masked && (
                    <p className="text-muted-foreground text-xs">Nomor pemohon pada formulir: {request.requester_phone_masked}</p>
                )}
                <InputError message={errors.phone} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="c-basis">Dasar komunikasi *</Label>
                <NativeSelect id="c-basis" value={data.legal_basis} onChange={(e) => setData('legal_basis', e.target.value)}>
                    {Object.entries(options.legal_bases).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
                <InputError message={errors.legal_basis} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="c-method">Cara verifikasi *</Label>
                <NativeSelect id="c-method" value={data.verification_method} onChange={(e) => setData('verification_method', e.target.value)}>
                    {Object.entries(options.verification_methods).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="c-note">Catatan dasar komunikasi</Label>
                <Input
                    id="c-note"
                    value={data.legal_basis_note}
                    onChange={(e) => setData('legal_basis_note', e.target.value)}
                    placeholder="Mis. nomor formulir persetujuan"
                />
            </div>
            <label className="flex items-start gap-2 text-sm md:col-span-2">
                <Checkbox checked={data.verified} onCheckedChange={(value) => setData('verified', value === true)} className="mt-0.5" />
                Saya telah memverifikasi bahwa nomor ini milik penerima/keluarga yang sah dan dasar komunikasinya tercatat.
            </label>
            <InputError message={errors.verified} />
            <div className="flex gap-2 md:col-span-2">
                <Button type="submit" disabled={processing || !data.verified}>
                    {processing ? <LoaderCircle className="animate-spin" /> : <ShieldCheck />} Simpan kontak terverifikasi
                </Button>
                {canCancel && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        Batal
                    </Button>
                )}
            </div>
        </form>
    );
}
