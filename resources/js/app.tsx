import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { configureFormatting } from './lib/format';
import { type AppSettings } from './types';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        configureFormatting(props.initialPage.props.app as AppSettings | undefined);
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#D32F2F',
    },
});

// This will set light / dark mode on load...
initializeTheme();
