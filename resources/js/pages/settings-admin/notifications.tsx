import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Save, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Rule = {
    id: number;
    event: string;
    event_label: string;
    name: string;
    role_id: number | null;
    work_unit_id: number | null;
    work_shift_id: number | null;
    on_duty_only: boolean;
    channels: string[];
    urgencies: string[] | null;
    is_active: boolean;
    role: string | null;
    unit: string | null;
    shift: string | null;
    matched_users: number;
};

type Named = { id: number; name: string };

interface Props {
    rules: Rule[];
    preview: Array<{ event: string; label: string; recipients: Array<{ name: string; channels: string[] }> }>;
    recentDeliveries: Array<{ id: number; event: string; channel: string; status: string; detail: string | null; created_at: string | null }>;
    options: {
        events: Record<string, string>;
        channels: Record<string, string>;
        urgencies: Record<string, string>;
        roles: Named[];
        units: Named[];
        shifts: Array<Named & { start_time: string; end_time: string }>;
    };
    pushConfigured: boolean;
    fallbackUrgencies: string[];
    can: { update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Penerima Notifikasi', href: '/settings/notifications' }];
const channelShort: Record<string, string> = { database: 'In-app', push: 'Push', email: 'Email', whatsapp: 'WhatsApp', sms: 'SMS' };

export default function NotificationSettings({ rules, preview, recentDeliveries, options, pushConfigured, fallbackUrgencies, can }: Props) {
    const [editing, setEditing] = useState<Rule | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Rule | null>(null);
    const [processing, setProcessing] = useState(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Penerima Notifikasi" />
            <div className="flex max-w-6xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Penerima Notifikasi"
                    description="Atur siapa yang menerima notifikasi berdasarkan role, unit, dan shift. Penerima tetap wajib memiliki hak akses melihat data terkait."
                    actions={
                        can.update && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Aturan baru
                            </Button>
                        )
                    }
                />
                {!pushConfigured && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Web Push belum aktif: isi kunci VAPID di server (<code>php artisan push:vapid-keys</code>). Notifikasi in-app dan suara tetap
                        berjalan.
                    </p>
                )}
                {rules.length === 0 && (
                    <p className="text-muted-foreground rounded-lg border px-4 py-3 text-sm">
                        Belum ada aturan. Saat ini semua pengguna yang berhak memverifikasi permintaan menerima notifikasi in-app dan push.
                    </p>
                )}
                {rules.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {rules.map((rule) => (
                            <li key={rule.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                                <div className="grid flex-1 gap-0.5">
                                    <span className="font-medium">
                                        {rule.name} <span className="text-muted-foreground font-normal">· {rule.event_label}</span>
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        Role: {rule.role ?? 'semua'} · Unit: {rule.unit ?? 'semua'} · Shift: {rule.shift ?? 'semua'}
                                        {rule.on_duty_only && ' (hanya saat jam shift)'} · Urgensi:{' '}
                                        {rule.urgencies?.map((value) => options.urgencies[value]).join(', ') || 'semua'}
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        Kanal: In-app{rule.channels.map((channel) => `, ${channelShort[channel] ?? channel}`).join('')} ·{' '}
                                        {rule.matched_users} pengguna cocok
                                    </span>
                                </div>
                                <StatusBadge label={rule.is_active ? 'Aktif' : 'Nonaktif'} tone={rule.is_active ? 'success' : 'neutral'} />
                                {can.update && (
                                    <span className="flex gap-1">
                                        <Button size="icon" variant="ghost" onClick={() => setEditing(rule)} aria-label={`Ubah ${rule.name}`}>
                                            <Pencil />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="text-destructive"
                                            onClick={() => setDeleting(rule)}
                                            aria-label={`Hapus ${rule.name}`}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="grid content-start gap-2 rounded-xl border p-5">
                        <h2 className="font-semibold">Pratinjau penerima saat ini</h2>
                        <p className="text-muted-foreground text-xs">Contoh untuk permintaan berurgensi darurat, pada jam saat halaman ini dibuka.</p>
                        {preview.map((event) => (
                            <div key={event.event} className="grid gap-1">
                                <span className="text-sm font-medium">
                                    {event.label} — {event.recipients.length} penerima
                                </span>
                                <ul className="text-muted-foreground grid gap-0.5 text-xs">
                                    {event.recipients.slice(0, 15).map((recipient) => (
                                        <li key={recipient.name}>
                                            {recipient.name}: {recipient.channels.map((channel) => channelShort[channel] ?? channel).join(', ')}
                                        </li>
                                    ))}
                                    {event.recipients.length > 15 && <li>… dan {event.recipients.length - 15} lainnya</li>}
                                </ul>
                            </div>
                        ))}
                        <p className="text-muted-foreground text-xs">
                            Email/WhatsApp/SMS hanya dikirim untuk urgensi: {fallbackUrgencies.map((value) => options.urgencies[value]).join(', ')}.
                        </p>
                    </section>
                    <section className="grid content-start gap-2 rounded-xl border p-5">
                        <h2 className="font-semibold">Pengiriman terakhir (push/email/WA/SMS)</h2>
                        {recentDeliveries.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada.</p>
                        ) : (
                            <ul className="grid gap-1 text-xs">
                                {recentDeliveries.map((delivery) => (
                                    <li key={delivery.id} className="flex flex-wrap gap-1.5">
                                        <span className="text-muted-foreground">{formatDateTime(delivery.created_at)}</span>
                                        <span>{channelShort[delivery.channel] ?? delivery.channel}</span>
                                        <span
                                            className={
                                                delivery.status === 'sent'
                                                    ? 'text-emerald-700 dark:text-emerald-300'
                                                    : delivery.status === 'failed'
                                                      ? 'text-destructive'
                                                      : 'text-muted-foreground'
                                            }
                                        >
                                            {delivery.status === 'sent' ? 'terkirim' : delivery.status === 'failed' ? 'gagal' : 'dilewati'}
                                        </span>
                                        {delivery.detail && <span className="text-muted-foreground">— {delivery.detail}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
            {editing && <RuleDialog rule={editing === 'new' ? null : editing} options={options} onClose={() => setEditing(null)} />}
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={`Hapus aturan ${deleting?.name ?? ''}?`}
                destructive
                processing={processing}
                confirmLabel="Hapus"
                onConfirm={() =>
                    deleting &&
                    router.delete(route('settings.notifications.destroy', deleting.id), {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                        onSuccess: () => setDeleting(null),
                    })
                }
            />
        </AppLayout>
    );
}

function RuleDialog({ rule, options, onClose }: { rule: Rule | null; options: Props['options']; onClose: () => void }) {
    const { data, setData, post, put, processing, errors } = useForm({
        event: rule?.event ?? Object.keys(options.events)[0],
        name: rule?.name ?? '',
        role_id: rule?.role_id ? String(rule.role_id) : '',
        work_unit_id: rule?.work_unit_id ? String(rule.work_unit_id) : '',
        work_shift_id: rule?.work_shift_id ? String(rule.work_shift_id) : '',
        on_duty_only: (rule?.on_duty_only ?? false) as boolean,
        channels: rule?.channels ?? ['push'],
        urgencies: rule?.urgencies ?? [],
        is_active: (rule?.is_active ?? true) as boolean,
    });
    const toggle = (key: 'channels' | 'urgencies', value: string, checked: boolean) =>
        setData(key, checked ? [...data[key], value] : data[key].filter((item) => item !== value));

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (rule) {
            put(route('settings.notifications.update', rule.id), options);
        } else {
            post(route('settings.notifications.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{rule ? 'Ubah aturan penerima' : 'Aturan penerima baru'}</DialogTitle>
                        <DialogDescription>Kosongkan role/unit/shift untuk “semua”. Notifikasi in-app selalu dikirim.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 md:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="r-event">Jenis notifikasi</Label>
                            <NativeSelect id="r-event" value={data.event} onChange={(e) => setData('event', e.target.value)}>
                                {Object.entries(options.events).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="r-name">Nama aturan *</Label>
                            <Input
                                id="r-name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder="Petugas bank darah shift malam"
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="r-role">Role</Label>
                            <NativeSelect id="r-role" value={data.role_id} onChange={(e) => setData('role_id', e.target.value)}>
                                <option value="">Semua role</option>
                                {options.roles.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="r-unit">Unit kerja</Label>
                            <NativeSelect id="r-unit" value={data.work_unit_id} onChange={(e) => setData('work_unit_id', e.target.value)}>
                                <option value="">Semua unit</option>
                                {options.units.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="r-shift">Shift</Label>
                            <NativeSelect id="r-shift" value={data.work_shift_id} onChange={(e) => setData('work_shift_id', e.target.value)}>
                                <option value="">Semua shift</option>
                                {options.shifts.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.start_time.slice(0, 5)}–{item.end_time.slice(0, 5)})
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <Checkbox checked={data.on_duty_only} onCheckedChange={(value) => setData('on_duty_only', value === true)} />
                            Hanya pegawai yang sedang dalam jam shift-nya
                        </label>
                    </div>
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1 text-sm font-medium">Kanal tambahan</legend>
                        {Object.entries(options.channels).map(([value, label]) => (
                            <label key={value} className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={data.channels.includes(value)}
                                    onCheckedChange={(checked) => toggle('channels', value, checked === true)}
                                />
                                {label}
                            </label>
                        ))}
                        <InputError message={errors.channels} />
                    </fieldset>
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1 text-sm font-medium">Hanya untuk urgensi (kosong = semua)</legend>
                        <div className="flex flex-wrap gap-4">
                            {Object.entries(options.urgencies).map(([value, label]) => (
                                <label key={value} className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={data.urgencies.includes(value)}
                                        onCheckedChange={(checked) => toggle('urgencies', value, checked === true)}
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(value) => setData('is_active', value === true)} />
                        Aturan aktif
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
