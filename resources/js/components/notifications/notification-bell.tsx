import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { formatDateTime } from '@/lib/format';
import { type Feed, type FeedItem, jsonRequest, playAlert, setSoundEnabled, soundEnabled } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell, BellRing, Check, CheckCheck, Volume2, VolumeX } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

const SEEN_KEY = 'simudd.notifications-seen-at';

function readSeen(): string | null {
    try {
        return window.sessionStorage.getItem(SEEN_KEY);
    } catch {
        return null;
    }
}

function writeSeen(value: string): void {
    try {
        window.sessionStorage.setItem(SEEN_KEY, value);
    } catch {
        // penyimpanan tidak tersedia: abaikan
    }
}

/**
 * Lonceng notifikasi in-app dengan polling ringan dan suara untuk notifikasi baru
 * (hanya bila halaman sudah disentuh pengguna dan suara tidak dimatikan).
 */
export function NotificationBell() {
    const { notifications, auth } = usePage<SharedData>().props;
    const [feed, setFeed] = useState<Feed>({ unread: notifications?.unread ?? 0, unacknowledged: 0, items: [] });
    const [sound, setSound] = useState(true);
    const [ringing, setRinging] = useState(false);
    const interval = Math.max(10, notifications?.poll_interval ?? 20) * 1000;
    const enabled = !auth.is_hospital_user && notifications !== null;
    const loading = useRef(false);

    const refresh = useCallback(async () => {
        if (loading.current) {
            return;
        }

        loading.current = true;

        try {
            const data = await jsonRequest<Feed>(route('notifications.feed'));
            const newest = data.items[0]?.created_at ?? null;
            const seen = readSeen();

            if (newest && seen && newest > seen) {
                const fresh = data.items.filter((item) => !item.read_at && item.created_at !== null && item.created_at > seen);

                if (fresh.length > 0) {
                    setRinging(true);
                    playAlert(fresh.some((item) => item.urgency === 'emergency'));
                }
            }

            if (newest && (!seen || newest > seen)) {
                writeSeen(newest);
            }

            setFeed(data);
        } catch {
            // jaringan terputus: coba lagi pada interval berikutnya
        } finally {
            loading.current = false;
        }
    }, []);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        setSound(soundEnabled());
        void refresh();
        const timer = window.setInterval(() => void refresh(), interval);

        return () => window.clearInterval(timer);
    }, [enabled, refresh, interval]);

    if (!enabled) {
        return null;
    }

    const acknowledge = async (item: FeedItem) => {
        await jsonRequest(route('notifications.acknowledge', item.id), 'POST').catch(() => undefined);
        void refresh();
    };

    const open = async (item: FeedItem) => {
        if (!item.read_at) {
            await jsonRequest(route('notifications.read', item.id), 'POST').catch(() => undefined);
        }

        if (item.url) {
            router.visit(item.url);
        } else {
            void refresh();
        }
    };

    return (
        <DropdownMenu onOpenChange={(value) => value && setRinging(false)}>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" className="relative" aria-label={`Notifikasi, ${feed.unread} belum dibaca`}>
                    {ringing ? <BellRing className="text-primary animate-pulse" /> : <Bell />}
                    {feed.unread > 0 && (
                        <span className="bg-primary text-primary-foreground absolute -top-0.5 -right-0.5 flex min-w-4 items-center justify-center rounded-full px-1 text-[10px] leading-4 font-semibold tabular-nums">
                            {feed.unread > 99 ? '99+' : feed.unread}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-[22rem] p-0">
                <div className="flex items-center justify-between border-b px-3 py-2">
                    <span className="text-sm font-semibold">Notifikasi</span>
                    <span className="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-7"
                            aria-label={sound ? 'Matikan suara notifikasi' : 'Aktifkan suara notifikasi'}
                            title={sound ? 'Suara aktif saat dashboard terbuka' : 'Suara mati'}
                            onClick={() => {
                                setSoundEnabled(!sound);
                                setSound(!sound);

                                if (!sound) {
                                    playAlert();
                                }
                            }}
                        >
                            {sound ? <Volume2 className="size-4" /> : <VolumeX className="size-4" />}
                        </Button>
                        {feed.unread > 0 && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="h-7 text-xs"
                                onClick={async () => {
                                    await jsonRequest(route('notifications.read-all'), 'POST').catch(() => undefined);
                                    void refresh();
                                }}
                            >
                                <CheckCheck className="size-3.5" /> Tandai dibaca
                            </Button>
                        )}
                    </span>
                </div>
                <ul className="max-h-96 overflow-y-auto">
                    {feed.items.length === 0 && <li className="text-muted-foreground px-3 py-8 text-center text-sm">Belum ada notifikasi.</li>}
                    {feed.items.map((item) => (
                        <li key={item.id} className={cn('border-b px-3 py-2.5 last:border-0', !item.read_at && 'bg-primary/5')}>
                            <button type="button" className="grid w-full gap-0.5 text-left" onClick={() => void open(item)}>
                                <span className={cn('text-sm', !item.read_at && 'font-semibold', item.urgency === 'emergency' && 'text-destructive')}>
                                    {item.title}
                                </span>
                                <span className="text-muted-foreground text-xs">{item.body}</span>
                                <span className="text-muted-foreground text-[11px]">{formatDateTime(item.created_at)}</span>
                            </button>
                            <div className="mt-1 flex justify-end">
                                {item.acknowledged_at ? (
                                    <span className="text-muted-foreground text-[11px]">Ditindaklanjuti</span>
                                ) : (
                                    <Button variant="ghost" size="sm" className="h-6 text-[11px]" onClick={() => void acknowledge(item)}>
                                        <Check className="size-3" /> Tandai ditindaklanjuti
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
                <div className="border-t px-3 py-2 text-center">
                    <Link href={route('notifications.index')} className="text-primary text-xs font-medium hover:underline">
                        Semua notifikasi & notifikasi perangkat
                    </Link>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
