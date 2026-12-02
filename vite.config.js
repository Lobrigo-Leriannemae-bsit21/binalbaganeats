import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

const devServerHost = process.env.VITE_DEV_SERVER_HOST;

export default defineConfig({
    plugins: [
        laravel({
            // CSS is imported from app.js, so one entry point is enough.
            input: ['resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        host: devServerHost ? '0.0.0.0' : 'localhost',
        ...(devServerHost ? { hmr: { host: devServerHost } } : {}),
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});