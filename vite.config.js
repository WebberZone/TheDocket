import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const appUrl = loadEnv(mode, process.cwd(), '').APP_URL;
    let host = null;

    try {
        const hostname = new URL(appUrl ?? '').hostname;
        host = hostname.endsWith('.test') ? hostname : null;
    } catch {}

    return {
        // Small files would become data: URLs, which the CSP blocks.
        build: { assetsInlineLimit: 0 },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
                detectTls: host,
            }),
            tailwindcss(),
        ],
    };
});
