import { SimulationBadge } from '@/components/communications/message-ui';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Save, Send } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Field = { label: string; type: 'text' | 'secret' | 'select'; options?: Record<string, string>; required?: boolean };

type Driver = { label: string; channels: string[]; simulation: boolean; fields: Record<string, Field> };

type Channel = {
    channel: string;
    label: string;
    configured: boolean;
    driver: string | null;
    sender: string | null;
    is_active: boolean;
    usable: boolean;
    values: Record<string, { stored?: boolean; value?: string | null }>;
    last_test_at: string | null;
    last_test_status: string | null;
    last_test_message: string | null;
    updated_by: string | null;
    updated_at: string | null;
};

interface Props {
    channels: Channel[];
    drivers: Record<string, Driver>;
    production: boolean;
    mockAllowedInProduction: boolean;
    can: { update: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Gateway WhatsApp/SMS', href: '/settings/messaging' }];

export default function MessagingSettings({ channels, drivers, production, mockAllowedInProduction, can }: Props) {
    const onlySimulation = Object.values(drivers).every((driver) => driver.simulation);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gateway WhatsApp/SMS" />
            <div className="flex max-w-5xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Gateway WhatsApp/SMS"
                    description="Kanal hanya dapat dipakai bila gateway aktif. Kredensial disimpan terenkripsi dan tidak pernah ditampilkan kembali."
                />
                {onlySimulation && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Belum ada provider produksi yang terpasang. Saat ini hanya tersedia provider <strong>uji (mock)</strong> untuk mencoba alur
                        antrean dan log — pesan tidak benar-benar dikirim. Driver WhatsApp Business/SMS gateway ditambahkan setelah provider, biaya,
                        dan kredensial resmi disetujui.
                        {production && !mockAllowedInProduction && ' Di production, provider uji tidak dapat diaktifkan.'}
                    </p>
                )}
                <div className="grid gap-4 lg:grid-cols-2">
                    {channels.map((channel) => (
                        <ChannelCard key={channel.channel} channel={channel} drivers={drivers} canUpdate={can.update} />
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}

function ChannelCard({ channel, drivers, canUpdate }: { channel: Channel; drivers: Record<string, Driver>; canUpdate: boolean }) {
    const available = Object.entries(drivers).filter(([, driver]) => driver.channels.includes(channel.channel));
    const initialDriver = channel.driver ?? available[0]?.[0] ?? '';
    const { data, setData, put, processing, errors } = useForm({
        driver: initialDriver,
        sender: channel.sender ?? '',
        is_active: channel.is_active as boolean,
        credentials: Object.fromEntries(
            Object.entries(drivers[initialDriver]?.fields ?? {}).map(([key, field]) => [
                key,
                field.type === 'secret' ? '' : (channel.values[key]?.value ?? Object.keys(field.options ?? {})[0] ?? ''),
            ]),
        ) as Record<string, string>,
    });
    const test = useForm({ phone: '' });
    const driver = drivers[data.driver];
    const errorFor = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('settings.messaging.update', channel.channel), { preserveScroll: true });
    };

    return (
        <section className="grid content-start gap-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">{channel.label}</h2>
                <span className="flex items-center gap-1.5">
                    {channel.configured && drivers[channel.driver ?? '']?.simulation && <SimulationBadge />}
                    <StatusBadge
                        label={channel.usable ? 'Aktif' : channel.configured ? 'Tidak aktif' : 'Belum dikonfigurasi'}
                        tone={channel.usable ? 'success' : 'neutral'}
                    />
                </span>
            </div>

            <form onSubmit={submit} className="grid gap-3">
                <fieldset disabled={!canUpdate} className="grid gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor={`${channel.channel}-driver`}>Provider</Label>
                        <NativeSelect
                            id={`${channel.channel}-driver`}
                            value={data.driver}
                            onChange={(e) => {
                                const next = drivers[e.target.value];
                                setData({
                                    ...data,
                                    driver: e.target.value,
                                    credentials: Object.fromEntries(
                                        Object.entries(next?.fields ?? {}).map(([key, field]) => [
                                            key,
                                            field.type === 'select' ? Object.keys(field.options ?? {})[0] : '',
                                        ]),
                                    ),
                                });
                            }}
                        >
                            {available.map(([key, item]) => (
                                <option key={key} value={key}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.driver} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`${channel.channel}-sender`}>Pengirim (nomor/ID pengirim)</Label>
                        <Input id={`${channel.channel}-sender`} value={data.sender} onChange={(e) => setData('sender', e.target.value)} />
                    </div>
                    {Object.entries(driver?.fields ?? {}).map(([key, field]) => (
                        <div key={key} className="grid gap-1.5">
                            <Label htmlFor={`${channel.channel}-${key}`}>
                                {field.label}
                                {field.required ? ' *' : ''}
                            </Label>
                            {field.type === 'select' ? (
                                <NativeSelect
                                    id={`${channel.channel}-${key}`}
                                    value={data.credentials[key] ?? ''}
                                    onChange={(e) => setData('credentials', { ...data.credentials, [key]: e.target.value })}
                                >
                                    {Object.entries(field.options ?? {}).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ) : (
                                <Input
                                    id={`${channel.channel}-${key}`}
                                    type={field.type === 'secret' ? 'password' : 'text'}
                                    autoComplete="off"
                                    value={data.credentials[key] ?? ''}
                                    placeholder={
                                        field.type === 'secret' && channel.values[key]?.stored
                                            ? 'Tersimpan — kosongkan untuk tetap memakai nilai lama'
                                            : undefined
                                    }
                                    onChange={(e) => setData('credentials', { ...data.credentials, [key]: e.target.value })}
                                />
                            )}
                            <InputError message={errorFor(`credentials.${key}`)} />
                        </div>
                    ))}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={data.is_active} onCheckedChange={(value) => setData('is_active', value === true)} />
                        Aktifkan kanal {channel.label}
                    </label>
                </fieldset>
                {canUpdate && (
                    <Button type="submit" disabled={processing} className="justify-self-start">
                        {processing ? <LoaderCircle className="animate-spin" /> : <Save />} Simpan
                    </Button>
                )}
            </form>

            {channel.configured && canUpdate && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        test.post(route('settings.messaging.test', channel.channel), { preserveScroll: true, onSuccess: () => test.reset() });
                    }}
                    className="grid gap-1.5 border-t pt-4"
                >
                    <Label htmlFor={`${channel.channel}-test`}>Uji kirim ke nomor</Label>
                    <div className="flex gap-2">
                        <Input
                            id={`${channel.channel}-test`}
                            type="tel"
                            value={test.data.phone}
                            onChange={(e) => test.setData('phone', e.target.value)}
                            placeholder="08…"
                        />
                        <Button type="submit" variant="outline" disabled={test.processing || test.data.phone === ''}>
                            <Send /> Uji
                        </Button>
                    </div>
                    <InputError message={test.errors.phone} />
                </form>
            )}

            {(channel.last_test_at || channel.updated_at) && (
                <dl className="text-muted-foreground grid gap-1 text-xs">
                    {channel.last_test_at && (
                        <div>
                            Uji terakhir {formatDateTime(channel.last_test_at)}:{' '}
                            <span className={channel.last_test_status === 'success' ? 'text-emerald-700 dark:text-emerald-300' : 'text-destructive'}>
                                {channel.last_test_status === 'success' ? 'berhasil' : 'gagal'}
                            </span>
                            {channel.last_test_message && ` — ${channel.last_test_message}`}
                        </div>
                    )}
                    {channel.updated_at && (
                        <div>
                            Diubah {formatDateTime(channel.updated_at)}
                            {channel.updated_by && ` oleh ${channel.updated_by}`}
                        </div>
                    )}
                </dl>
            )}
        </section>
    );
}
