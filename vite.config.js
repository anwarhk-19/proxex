import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { cpSync } from 'node:fs';
import { defineConfig } from 'vite';

// PDF.js loads these by name while drawing: fonts, character maps and image decoders.
const pdfAssets = {
    name: 'pdf-assets',
    buildStart() {
        for (const folder of ['cmaps', 'standard_fonts', 'wasm', 'iccs']) {
            cpSync(`node_modules/pdfjs-dist/${folder}`, `public/pdfjs/${folder}`, { recursive: true });
        }
    },
};

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.ts'], refresh: true }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
        pdfAssets,
    ],
    resolve: { alias: { '@': '/resources/js' } },
    server: { watch: { ignored: ['**/storage/**'] } },
});
