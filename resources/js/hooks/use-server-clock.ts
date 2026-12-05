import { useEffect, useState } from 'react';

/**
 * Jam yang mengikuti waktu server (bukan jam perangkat).
 * Selisih dihitung sekali saat halaman dimuat; pencatatan absen tetap memakai jam server.
 */
export function useServerClock(serverTimeIso: string): Date {
    const [offset] = useState(() => new Date(serverTimeIso).getTime() - Date.now());
    const [now, setNow] = useState(() => new Date(Date.now() + offset));

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date(Date.now() + offset)), 1000);

        return () => window.clearInterval(timer);
    }, [offset]);

    return now;
}
