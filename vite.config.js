import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import fs from 'fs';
import path from 'path';

function getThemeEntries() {
    const themesDir = path.resolve(__dirname, 'resources/themes');
    const entries = [];

    if (fs.existsSync(themesDir)) {
        for (const theme of fs.readdirSync(themesDir)) {
            const themeDir = path.join(themesDir, theme);
            if (!fs.statSync(themeDir).isDirectory()) continue;

            for (const rel of [
                'css/theme.css', 'js/theme.js',
                // A theme's own editor, when it ships one.
                'editor/js/frame.js',
                'editor/css/panel.css', 'editor/js/panel.js',
            ]) {
                const entry = `resources/themes/${theme}/${rel}`;
                if (fs.existsSync(path.resolve(__dirname, entry))) entries.push(entry);
            }

            // Page stylesheets: CSS that only some pages need (checkout, the
            // account pages) stays out of the bundle every page loads. Each
            // css/pages/*.css is its own entry, pulled in by the page's view.
            const pagesDir = path.join(themeDir, 'css/pages');
            if (fs.existsSync(pagesDir) && fs.statSync(pagesDir).isDirectory()) {
                for (const file of fs.readdirSync(pagesDir)) {
                    if (file.endsWith('.css')) entries.push(`resources/themes/${theme}/css/pages/${file}`);
                }
            }
        }
    }

    return entries;
}

// Extensions ship their own page CSS (never inline in Blade — house rule) as
// extensions/{slug}/resources/css/*.css, each compiled as its own entry and
// pulled in by that extension's view via @push('head') + @vite(...).
function getExtensionEntries() {
    const extensionsDir = path.resolve(__dirname, 'extensions');
    const entries = [];

    if (fs.existsSync(extensionsDir)) {
        for (const ext of fs.readdirSync(extensionsDir)) {
            const cssDir = path.join(extensionsDir, ext, 'resources/css');
            if (!fs.existsSync(cssDir) || !fs.statSync(cssDir).isDirectory()) continue;

            for (const file of fs.readdirSync(cssDir)) {
                if (file.endsWith('.css')) entries.push(`extensions/${ext}/resources/css/${file}`);
            }
        }
    }

    return entries;
}

// An admin page drawn with the UI kit may ship its own stylesheet and
// script: resources/css/pages/*.css and resources/js/pages/*.js, each its
// own entry, which the page names in its layout's styles.
function getAdminPageEntries() {
    const entries = [];

    for (const [dir, ext] of [['resources/css/pages', '.css'], ['resources/js/pages', '.js']]) {
        const full = path.resolve(__dirname, dir);
        if (!fs.existsSync(full) || !fs.statSync(full).isDirectory()) continue;

        for (const file of fs.readdirSync(full)) {
            if (file.endsWith(ext)) entries.push(`${dir}/${file}`);
        }
    }

    return entries;
}

export default defineConfig({
    // A theme or extension may be a link to a folder outside the app (a
    // package being developed in its own repository). Resolve its imports
    // from the app, where the dependencies are installed, not from the
    // folder the link points to.
    resolve: {
        preserveSymlinks: true,
    },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/admin/admin.css',
                // The admin pages' Tailwind, scoped to their content so it
                // never restyles the UI kit's frame (see postcss.config.js).
                'resources/css/admin/tailwind.css',
                // The admin sign-in pages' layout, beside the kit's stylesheet.
                'resources/css/admin/auth.css',
                'resources/css/storefront/no-theme.css',
                'resources/js/admin/admin.js',
                // The media library, printed by <x-media-library /> on any
                // page that offers it, the admin's and a theme editor's alike.
                // Its page tools are part of the same script.
                'resources/css/media-library/media-library.css',
                'resources/js/media-library/index.js',
                // Contractual manifest keys: the shells preload these via
                // Vite::asset(), which throws on a manifest miss.
                'resources/fonts/Archivo-latin.woff2',
                'resources/fonts/JetBrainsMono.woff2',
                // The admin UI kit: its stylesheet (plain CSS, which
                // postcss.config.js keeps out of the Tailwind pass) and its
                // script. Only the kit's admin layout loads them, so they
                // never reach the storefront.
                'resources/css/ui/admin.css',
                'resources/js/ui/admin.js',
                ...getAdminPageEntries(),
                ...getThemeEntries(),
                ...getExtensionEntries(),
            ],
            refresh: true,
        }),
    ],
});
