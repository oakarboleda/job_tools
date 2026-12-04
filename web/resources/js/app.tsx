import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';

type PageModule = { default: ComponentType<any> };

const pages = import.meta.glob<PageModule>('./Pages/**/*.tsx');

createInertiaApp({
    title: (title) => (title ? `${title}` : 'CareerSift'),
    resolve: async (name) => {
        const load = pages[`./Pages/${name}.tsx`];

        if (!load) {
            throw new Error(`Unknown Inertia page: ${name}`);
        }

        return (await load()).default;
    },
    setup({ el, App, props }) {
        if (el) {
            createRoot(el).render(<App {...props} />);
        }
    },
});
