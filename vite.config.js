import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import crypto from 'crypto';
import fs from 'fs';
import path from 'path';

function stampServiceWorkerVersion() {
    return {
        name: 'stockedp-sw-version',
        apply: 'build',
        closeBundle() {
            const manifestPath = path.resolve(__dirname, 'public/build/manifest.json');
            const swPath = path.resolve(__dirname, 'public/sw.js');
            if (!fs.existsSync(manifestPath) || !fs.existsSync(swPath)) return;

            const hash = crypto
                .createHash('sha256')
                .update(fs.readFileSync(manifestPath))
                .digest('hex')
                .slice(0, 12);

            const swContent = fs.readFileSync(swPath, 'utf8');
            const updated = swContent.replace(
                /const BUILD_VERSION = '[^']+';/,
                `const BUILD_VERSION = '${hash}';`
            );
            if (updated !== swContent) {
                fs.writeFileSync(swPath, updated, 'utf8');
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                    optimizedFallbacks: false,
                }),
            ],
        }),
        tailwindcss(),
        vue(),
        stampServiceWorkerVersion(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
            '@shared': path.resolve(__dirname, 'resources/js/shared'),
            '@features': path.resolve(__dirname, 'resources/js/features'),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
