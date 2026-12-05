import { useCallback, useState } from 'react';

export type GeolocationState =
    | { status: 'idle' }
    | { status: 'locating' }
    | { status: 'ready'; latitude: number; longitude: number; accuracy: number }
    | { status: 'error'; message: string };

/** Mengambil posisi GPS sekali dengan akurasi tinggi dan pesan galat berbahasa Indonesia. */
export function useGeolocation() {
    const [state, setState] = useState<GeolocationState>({ status: 'idle' });

    const locate = useCallback(() => {
        if (!window.isSecureContext) {
            setState({ status: 'error', message: 'Lokasi hanya dapat diakses melalui koneksi aman (HTTPS).' });
            return;
        }

        if (!('geolocation' in navigator)) {
            setState({ status: 'error', message: 'Perangkat atau browser ini tidak mendukung GPS.' });
            return;
        }

        setState({ status: 'locating' });

        navigator.geolocation.getCurrentPosition(
            (position) =>
                setState({
                    status: 'ready',
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                }),
            (error) => {
                const messages: Record<number, string> = {
                    1: 'Izin lokasi ditolak. Buka pengaturan situs di browser, izinkan Lokasi, lalu muat ulang halaman.',
                    2: 'Lokasi tidak tersedia. Pastikan GPS aktif dan coba di area terbuka.',
                    3: 'Waktu mencari lokasi habis. Coba lagi.',
                };
                setState({ status: 'error', message: messages[error.code] ?? 'Gagal mengambil lokasi.' });
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    }, []);

    return { state, locate };
}
