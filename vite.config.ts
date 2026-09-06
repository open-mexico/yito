import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import { configDefaults } from 'vitest/config';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
    test: {
        environment: 'jsdom',
        exclude: [...configDefaults.exclude],
        include: ['resources/js/**/*.{test,spec}.{ts,js}'],
        globals: true,
    },
    resolve: {
        alias: [
            {
                find: /^leaflet$/,
                replacement: 'leaflet/dist/leaflet-src.esm.js',
            },
        ],
    },
});
