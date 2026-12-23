import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { clerkPlugin } from '@clerk/vue';
import './bootstrap';

const clerkPublishableKey = import.meta.env.VITE_CLERK_PUBLISHABLE_KEY;

createInertiaApp({
    title: (title) => (title ? `${title} — Tender Bidding` : 'Tender Bidding'),
    resolve: async (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue');
        const loader = pages[`./Pages/${name}.vue`];
        if (!loader) {
            throw new Error(`Inertia page not found: ${name}`);
        }
        return await loader();
    },
    setup({ el, App, props, plugin }) {
        const vueApp = createApp({ render: () => h(App, props) });
        vueApp.use(plugin);
        if (clerkPublishableKey && !clerkPublishableKey.startsWith('pk_test_placeholder')) {
            vueApp.use(clerkPlugin, { publishableKey: clerkPublishableKey });
        }
        vueApp.config.globalProperties.route = window.route;
        vueApp.mount(el);
    },
    progress: {
        color: '#f59e0b',
    },
});
