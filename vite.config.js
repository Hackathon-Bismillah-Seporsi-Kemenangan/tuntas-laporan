import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/aduan.js'],
            refresh: true,
            // Poppins (OFL) from files in the repo: the VPS build has no reliable route to fonts.bunny.net.
            fonts: [
                local('Poppins', {
                    // Metric-matched fallbacks need the optional "fontaine" package; plain fallbacks are fine here.
                    optimizedFallbacks: false,
                    variants: [400, 500, 600].map((weight) => ({ src: `resources/fonts/poppins-latin-${weight}-normal.woff2`, weight })),
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
