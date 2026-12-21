import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Builds the assets of the core in the place where another Laravel application publishes them (ADR-0015).
export default defineConfig({
    // The content security policy blocks data: addresses, so small fonts and images stay files.
    build: { assetsInlineLimit: 0 },
    plugins: [
        laravel({
            input: ['core/resources/css/app.css', 'core/resources/js/app.js'],
            buildDirectory: 'vendor/openbalans',
            refresh: ['core/resources/views/**', 'core/routes/**'],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
