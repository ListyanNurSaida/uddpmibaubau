import { MessagePreview, MessageStatusBadge, type MessageRow } from '@/components/communications/message-ui';
import { Info } from '@/components/distribution/request-ui';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import PageHeader from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { useState } from 'react';

interface Props {
    message: MessageRow & { body: string; legal_basis: string | null; verification_method: string | null; contact_revoked: boolean };
    attempts: Array<{
        id: number;
        event: string;
        driver: string | null;
        provider_message_id: string | null;
        error: string | null;
        user: string | null;
        created_at: string | null;
    }>;
    resendLimit: number;
    can: { resend: boolean };
}

const eventLabels: Record<string, string> = {
    queued: 'Masuk antrean',
    sent: 'Terkirim ke provider',
    failed: 'Gagal',
    retry: 'Gagal sementara — dijadwalkan ulang',
    resend: 'Kirim ulang manual',
};

export default function CommunicationShow({ message, attempts, resendLimit, can }: Props) {
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Komunikasi Penerima', href: '/communications' },
        { title: `Pesan #${message.id}`, href: `/communications/messages/${message.id}` },
    ];
    const canResend = can.resend && message.status === 'failed' && message.manual_resends < resendLimit && !message.contact_revoked;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Pesan #${message.id}`} />
            <div className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Pesan #${message.id}`}
                    description={`${message.channel_label} ke ${message.contact} · ${message.to_masked}`}
                    actions={
                        canResend && (
                            <Button onClick={() => setOpen(true)}>
                                <RotateCw /> Kirim ulang
                            </Button>
                        )
                    }
                />
                {message.simulation && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Dikirim melalui provider uji (mock). Pesan ini tidak benar-benar sampai ke penerima.
                    </p>
                )}
                <dl className="grid gap-4 rounded-xl border p-5 md:grid-cols-3">
                    <Info label="Status">
                        <MessageStatusBadge status={message.status} label={message.status_label} simulation={message.simulation} />
                        {message.last_error && <span className="text-destructive mt-1 block text-xs">{message.last_error}</span>}
                    </Info>
                    <Info label="Permintaan">
                        <Link href={route('requests.show', message.request_id)} className="font-mono underline">
                            {message.request_number}
                        </Link>
                    </Info>
                    <Info label="Status yang diberitahukan">{message.usage_status}</Info>
                    <Info label="Template">{message.template}</Info>
                    <Info label="ID provider">
                        <span className="font-mono text-xs">{message.provider_message_id}</span>
                    </Info>
                    <Info label="Percobaan / kirim ulang">
                        {message.attempts} / {message.manual_resends}
                    </Info>
                    <Info label="Dasar komunikasi">{message.legal_basis}</Info>
                    <Info label="Verifikasi kontak">{message.verification_method}</Info>
                    <Info label="Petugas">{message.creator}</Info>
                    {message.contact_revoked && (
                        <div className="text-destructive text-sm md:col-span-3">Kontak telah dinonaktifkan; pesan tidak dapat dikirim ulang.</div>
                    )}
                </dl>
                <section className="grid gap-2">
                    <h2 className="font-semibold">Isi pesan yang dikirim</h2>
                    <MessagePreview text={message.body} channel={message.channel} maxSegments={99} />
                </section>
                <section className="grid gap-2">
                    <h2 className="font-semibold">Log pengiriman</h2>
                    <ol className="divide-y rounded-xl border text-sm">
                        {attempts.map((attempt) => (
                            <li key={attempt.id} className="grid gap-0.5 px-4 py-2.5 md:grid-cols-[180px_1fr]">
                                <span className="text-muted-foreground text-xs">{formatDateTime(attempt.created_at)}</span>
                                <span>
                                    <strong>{eventLabels[attempt.event] ?? attempt.event}</strong>
                                    {attempt.user && <span className="text-muted-foreground"> · {attempt.user}</span>}
                                    {attempt.driver && <span className="text-muted-foreground"> · {attempt.driver}</span>}
                                    {attempt.provider_message_id && (
                                        <span className="text-muted-foreground font-mono text-xs"> · {attempt.provider_message_id}</span>
                                    )}
                                    {attempt.error && <span className="text-destructive block text-xs">{attempt.error}</span>}
                                </span>
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title="Kirim ulang pesan?"
                description={`Isi pesan sama. Sisa kirim ulang: ${resendLimit - message.manual_resends}.`}
                confirmLabel="Kirim ulang"
                processing={processing}
                onConfirm={() =>
                    router.post(
                        route('communications.resend', message.id),
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onSuccess: () => setOpen(false),
                        },
                    )
                }
            />
        </AppLayout>
    );
}
