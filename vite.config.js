import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Repair Phase 0 (DEP-03): the app is deployed under a sub-path
// (https://syntrix-eg.com/schoolfinder). A relative build base makes the
// url() references Vite writes into the compiled CSS (fonts) relative to
// the CSS file itself (e.g. `url(./font.woff2)`) instead of the root-absolute
// `/build/assets/...`, so they resolve under any prefix. Script/stylesheet
// tags are still emitted by Laravel's @vite helper from APP_URL/ASSET_URL.
// The dev server (`npm run dev`) keeps the plugin's default base.
export default defineConfig(({ command }) => ({
    base: command === 'build' ? './' : undefined,
    plugins: [
        tailwindcss(),
        laravel({
            input: [
                'resources/css/app.css', 'resources/js/app.js',
                'resources/css/eduhub.css', 'resources/js/eduhub.js',
                'resources/css/schools.css', 'resources/js/schools.js',
            ],
            refresh: true,
        }),
    ],
}));
