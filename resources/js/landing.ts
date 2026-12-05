/**
 * Interaksi ringan landing page publik (tanpa framework).
 * - Header berubah solid saat halaman digulir.
 * - Drawer navigasi mobile.
 * - Peta dimuat setelah halaman siap dan toggle Peta/Satelit.
 * - Detail komponen stok pada perangkat sentuh.
 */

function initStickyHeader(): void {
    const header = document.querySelector<HTMLElement>('[data-site-header]');

    if (!header) {
        return;
    }

    const update = () => {
        header.dataset.scrolled = window.scrollY > 24 ? 'true' : 'false';
    };

    update();
    window.addEventListener('scroll', update, { passive: true });
}

function initMobileDrawer(): void {
    const drawer = document.querySelector<HTMLElement>('[data-drawer]');
    const openButton = document.querySelector<HTMLButtonElement>('[data-drawer-open]');

    if (!drawer || !openButton) {
        return;
    }

    const setOpen = (open: boolean) => {
        drawer.hidden = !open;
        openButton.setAttribute('aria-expanded', String(open));
        document.body.classList.toggle('overflow-hidden', open);

        if (open) {
            drawer.querySelector<HTMLElement>('[data-drawer-close]')?.focus();
        } else {
            openButton.focus();
        }
    };

    openButton.addEventListener('click', () => setOpen(true));

    drawer.querySelectorAll<HTMLElement>('[data-drawer-close], [data-drawer-link]').forEach((element) => {
        element.addEventListener('click', () => setOpen(false));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !drawer.hidden) {
            setOpen(false);
        }
    });
}

function initMap(): void {
    const frame = document.querySelector<HTMLIFrameElement>('[data-map-frame]');

    if (!frame) {
        return;
    }

    const buildSource = (type: string) => {
        const query = encodeURIComponent(frame.dataset.query ?? '');

        return `https://maps.google.com/maps?q=${query}&t=${type}&z=15&ie=UTF8&iwloc=&output=embed`;
    };

    const load = () => {
        frame.src = buildSource('m');
    };

    if (document.readyState === 'complete') {
        load();
    } else {
        window.addEventListener('load', load, { once: true });
    }

    document.querySelectorAll<HTMLButtonElement>('[data-map-type]').forEach((button) => {
        button.addEventListener('click', () => {
            frame.src = buildSource(button.dataset.mapType ?? 'm');

            document.querySelectorAll<HTMLButtonElement>('[data-map-type]').forEach((other) => {
                other.setAttribute('aria-pressed', String(other === button));
            });
        });
    });
}

function initStockDetails(): void {
    document.querySelectorAll<HTMLButtonElement>('[data-stock-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const expanded = button.getAttribute('aria-expanded') === 'true';

            document.querySelectorAll<HTMLButtonElement>('[data-stock-toggle]').forEach((other) => {
                other.setAttribute('aria-expanded', 'false');
            });

            button.setAttribute('aria-expanded', String(!expanded));
        });
    });
}

function initLiveWitaClocks(): void {
    const targets = document.querySelectorAll<HTMLElement>('[data-wita-clock]');

    if (targets.length === 0) {
        return;
    }

    const formatter = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Makassar',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    });

    const formatNow = (): string => {
        const parts = formatter.formatToParts(new Date());
        const get = (type: Intl.DateTimeFormatPartTypes) => parts.find((part) => part.type === type)?.value ?? '00';

        return `${get('year')}-${get('month')}-${get('day')} ${get('hour')}:${get('minute')}:${get('second')} WITA`;
    };

    const render = () => {
        const formatted = formatNow();
        targets.forEach((el) => {
            el.textContent = formatted;
        });
    };

    render();
    const timer = window.setInterval(render, 1000);

    window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
}

initStickyHeader();
initMobileDrawer();
initMap();
initStockDetails();
initLiveWitaClocks();
