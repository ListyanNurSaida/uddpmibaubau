/**
 * Utilitas notifikasi dashboard: permintaan JSON ber-CSRF, suara, dan Web Push.
 * Semua kemampuan browser diperiksa dulu; tidak ada janji notifikasi bila
 * perangkat/izin tidak mendukung.
 */

export type FeedItem = {
    id: string;
    event: string | null;
    title: string;
    body: string;
    url: string | null;
    urgency: string | null;
    read_at: string | null;
    acknowledged_at: string | null;
    created_at: string | null;
};

export type Feed = { unread: number; unacknowledged: number; items: FeedItem[] };

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function jsonRequest<T>(url: string, method: 'GET' | 'POST' | 'DELETE' = 'GET', body?: unknown): Promise<T> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
            ...(method !== 'GET' ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error((data as { message?: string }).message || `Permintaan gagal (${response.status}).`);
    }

    return response.json() as Promise<T>;
}

/* ---------- Suara ---------- */

const SOUND_KEY = 'simudd.notification-sound';

export function soundEnabled(): boolean {
    try {
        return window.localStorage.getItem(SOUND_KEY) !== 'off';
    } catch {
        return true;
    }
}

export function setSoundEnabled(enabled: boolean): void {
    try {
        window.localStorage.setItem(SOUND_KEY, enabled ? 'on' : 'off');
    } catch {
        // penyimpanan tidak tersedia: abaikan
    }
}

/**
 * Bunyi dua nada via Web Audio (tanpa berkas). Browser hanya mengizinkan suara
 * setelah pengguna berinteraksi dengan halaman.
 */
export function playAlert(urgent = false): boolean {
    const activation = (navigator as Navigator & { userActivation?: { hasBeenActive: boolean } }).userActivation;

    if (!soundEnabled() || (activation && !activation.hasBeenActive)) {
        return false;
    }

    try {
        const Context = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;

        if (!Context) {
            return false;
        }

        const context = new Context();
        const tones = urgent ? [880, 660, 880, 660] : [880, 660];

        tones.forEach((frequency, index) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            const start = context.currentTime + index * 0.22;
            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.25, start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.2);
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.21);
        });
        window.setTimeout(() => void context.close(), tones.length * 250 + 200);

        return true;
    } catch {
        return false;
    }
}

/* ---------- Web Push ---------- */

export type PushState = 'unsupported' | 'insecure' | 'server-disabled' | 'denied' | 'prompt' | 'subscribed' | 'not-subscribed';

export function pushSupport(publicKey: string | null): PushState | null {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        return 'unsupported';
    }

    if (!window.isSecureContext) {
        return 'insecure';
    }

    if (!publicKey) {
        return 'server-disabled';
    }

    if (Notification.permission === 'denied') {
        return 'denied';
    }

    return null;
}

function urlBase64ToUint8Array(value: string): Uint8Array {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const raw = window.atob((value + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

async function registration(): Promise<ServiceWorkerRegistration> {
    return navigator.serviceWorker.register('/sw.js', { scope: '/' });
}

export async function currentPushState(publicKey: string | null): Promise<PushState> {
    const blocked = pushSupport(publicKey);

    if (blocked) {
        return blocked;
    }

    const existing = await navigator.serviceWorker.getRegistration('/');
    const subscription = await existing?.pushManager.getSubscription();

    if (subscription) {
        return 'subscribed';
    }

    return Notification.permission === 'granted' ? 'not-subscribed' : 'prompt';
}

/** Dipanggil hanya dari klik pengguna (permintaan izin kontekstual). */
export async function subscribePush(publicKey: string): Promise<PushState> {
    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        return permission === 'denied' ? 'denied' : 'prompt';
    }

    const worker = await registration();
    await navigator.serviceWorker.ready;
    const subscription =
        (await worker.pushManager.getSubscription()) ??
        (await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) as BufferSource }));

    await jsonRequest('/push-subscriptions', 'POST', subscription.toJSON());

    return 'subscribed';
}

export async function unsubscribePush(): Promise<PushState> {
    const existing = await navigator.serviceWorker.getRegistration('/');
    const subscription = await existing?.pushManager.getSubscription();

    if (subscription) {
        await jsonRequest('/push-subscriptions', 'DELETE', { endpoint: subscription.endpoint }).catch(() => undefined);
        await subscription.unsubscribe();
    }

    return 'not-subscribed';
}

export function isIosWithoutPwa(): boolean {
    const ios = /iPad|iPhone|iPod/.test(navigator.userAgent);
    const standalone =
        window.matchMedia?.('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;

    return ios && !standalone;
}
