/*
 * Service worker SIMUDD — khusus Web Push (tanpa cache offline).
 * Payload hanya berisi judul, isi singkat, dan URL internal; tidak ada data pasien.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: 'SIMUDD', body: event.data ? event.data.text() : '' };
    }

    const url = typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/notifications';

    event.waitUntil(
        self.registration.showNotification(data.title || 'SIMUDD', {
            body: data.body || '',
            tag: data.tag || undefined,
            renotify: Boolean(data.tag),
            requireInteraction: Boolean(data.requireInteraction),
            icon: '/favicon.ico',
            badge: '/favicon.ico',
            data: { url },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/notifications', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (client.url.startsWith(self.location.origin) && 'focus' in client) {
                    client.navigate(target);

                    return client.focus();
                }
            }

            return self.clients.openWindow(target);
        }),
    );
});
