import { Clock } from 'lucide-react';
import { useEffect, useState } from 'react';

const WITA_TIMEZONE = 'Asia/Makassar';

function formatWitaTime(date: Date): string {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: WITA_TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }).formatToParts(date);

    const get = (type: Intl.DateTimeFormatPartTypes) => parts.find((part) => part.type === type)?.value ?? '00';

    return `${get('hour')}:${get('minute')}:${get('second')} WITA`;
}

/**
 * Jam digital real-time zona waktu WITA (Asia/Makassar) yang diperbarui setiap detik
 * dan membersihkan interval saat komponen di-unmount.
 */
export default function LiveClock({ className = '' }: { className?: string }) {
    const [timeText, setTimeText] = useState<string>(() => formatWitaTime(new Date()));

    useEffect(() => {
        const update = () => setTimeText(formatWitaTime(new Date()));
        update();

        const intervalId = window.setInterval(update, 1000);

        return () => {
            window.clearInterval(intervalId);
        };
    }, []);

    return (
        <div
            className={`text-muted-foreground bg-muted/40 inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 font-mono text-xs font-medium tabular-nums ${className}`}
            aria-label="Waktu Indonesia Tengah (WITA)"
        >
            <Clock className="size-3.5 shrink-0" />
            <span>{timeText}</span>
        </div>
    );
}
