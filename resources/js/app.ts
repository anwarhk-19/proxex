import '@fontsource-variable/geist';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, type DefineComponent } from 'vue';

const appName = import.meta.env.VITE_APP_NAME || 'Proxex';

// Google's script stays in memory until the page is really left, so moving on from a page
// that has it always loads the next one from scratch.
if (document.getElementById('google-ads')) {
    router.on('before', ({ detail: { visit } }) => {
        window.location.assign(visit.url);
        return false;
    });
}

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob<DefineComponent>('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#1d5fe0' },
});
