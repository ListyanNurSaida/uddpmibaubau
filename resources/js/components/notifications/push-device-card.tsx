import { Button } from '@/components/ui/button';
import { currentPushState, isIosWithoutPwa, jsonRequest, type PushState, subscribePush, unsubscribePush } from '@/lib/notifications';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { BellOff, BellPlus, LoaderCircle, Send, Smartphone } from 'lucide-react';
import { useEffect, useState } from 'react';

const messages: Record<PushState, string> = {
    unsupported: 'Browser ini tidak mendukung Web Push. Notifikasi tetap muncul di lonceng saat dashboard terbuka.',
    insecure: 'Web Push hanya berfungsi di alamat HTTPS (atau localhost).',
    'server-disabled': 'Web Push belum dikonfigurasi di server (kunci VAPID). Hubungi administrator.',
    denied: 'Izin notifikasi untuk situs ini diblokir di browser. Ubah izin situs di pengaturan browser, lalu muat ulang halaman.',
    prompt: 'Aktifkan agar perangkat ini menerima notifikasi saat dashboard tidak terbuka.',
    'not-subscribed': 'Izin sudah diberikan, tetapi perangkat ini belum terdaftar.',
    subscribed: 'Perangkat ini terdaftar untuk menerima notifikasi push.',
};

/**
 * Kartu pengaturan Web Push perangkat ini. Izin hanya diminta saat pengguna
 * menekan tombol (kontekstual), dan statusnya dijelaskan apa adanya.
 */
export function PushDeviceCard() {
    const publicKey = usePage<SharedData>().props.notifications?.push_public_key ?? null;
    const [state, setState] = useState<PushState | null>(null);
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const [ios, setIos] = useState(false);

    useEffect(() => {
        setIos(isIosWithoutPwa());
        currentPushState(publicKey)
            .then(setState)
            .catch(() => setState('unsupported'));
    }, [publicKey]);

    const run = async (action: () => Promise<PushState | void>, success?: string) => {
        setBusy(true);
        setNote(null);

        try {
            const next = await action();

            if (next) {
                setState(next);
            }

            if (success) {
                setNote(success);
            }
        } catch (error) {
            setNote(error instanceof Error ? error.message : 'Terjadi kesalahan.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className="grid gap-3 rounded-xl border p-5">
            <div className="flex items-center gap-2">
                <Smartphone className="text-muted-foreground size-5" />
                <h2 className="font-semibold">Notifikasi perangkat ini</h2>
            </div>
            <p className="text-sm">{state ? messages[state] : 'Memeriksa dukungan browser…'}</p>
            {ios && (
                <p className="text-muted-foreground text-xs">
                    Di iPhone/iPad, Web Push hanya tersedia setelah situs ditambahkan ke Layar Utama (Bagikan → Tambahkan ke Layar Utama) dan dibuka
                    dari sana.
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {(state === 'prompt' || state === 'not-subscribed') && publicKey && (
                    <Button onClick={() => void run(() => subscribePush(publicKey), 'Perangkat terdaftar.')} disabled={busy}>
                        {busy ? <LoaderCircle className="animate-spin" /> : <BellPlus />} Aktifkan notifikasi perangkat
                    </Button>
                )}
                {state === 'subscribed' && (
                    <>
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={() =>
                                void run(async () => {
                                    const result = await jsonRequest<{ sent: number; total: number }>('/push-subscriptions/test', 'POST');
                                    setNote(
                                        `Uji terkirim ke ${result.sent} dari ${result.total} perangkat Anda. Bila tidak muncul, periksa pengaturan notifikasi sistem operasi.`,
                                    );
                                })
                            }
                        >
                            <Send /> Kirim uji
                        </Button>
                        <Button variant="ghost" disabled={busy} onClick={() => void run(unsubscribePush, 'Perangkat tidak lagi menerima push.')}>
                            <BellOff /> Nonaktifkan di perangkat ini
                        </Button>
                    </>
                )}
            </div>
            {note && <p className="text-muted-foreground text-xs">{note}</p>}
            <p className="text-muted-foreground text-xs">
                Pengiriman push bergantung pada browser, sistem operasi, mode hemat daya, dan koneksi. Jangan mengandalkan push sebagai satu-satunya
                kanal; pantau juga dashboard.
            </p>
        </section>
    );
}
