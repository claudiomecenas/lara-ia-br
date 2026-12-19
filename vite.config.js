import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/chat-recorder.js', 'resources/js/chat-emoji.js', 'resources/js/chat-pdf.js', 'resources/css/filament/admin/theme.css'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ]),
    build: {
        rolldownOptions: {
            output: {
                // The PDF worker ships as `.mjs`, and a server that does not know that extension
                // serves it as a download, so the browser refuses it and no thumbnail is drawn.
                // Only that file is renamed to `.js`; every other asset keeps Vite's default name.
                assetFileNames: (asset) =>
                    asset.names.includes('pdf.worker.min.mjs')
                        ? 'assets/pdf.worker.min-[hash].js'
                        : 'assets/[name]-[hash][extname]',
            },
        },
    },
    server: {
        cors: true,
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
