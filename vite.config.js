import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/scss/app.scss',
                // Font Awesome AYRI dosya: sayfanın ilk çizimini beklemesin diye
                // engellemeyen biçimde yüklenir (layouts/app.blade.php).
                'resources/scss/icons.scss',
                'resources/js/app.js',
                // Panel (/panel): kendi tasarımı, Bootstrap kullanmaz.
                'resources/scss/panel.scss',
                'resources/js/panel.js',
            ],
            refresh: true,
        }),
    ],
    css: {
        preprocessorOptions: {
            scss: {
                quietDeps: true,
                silenceDeprecations: ['import', 'global-builtin', 'color-functions', 'mixed-decls', 'if-function'],
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
