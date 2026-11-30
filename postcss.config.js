import tailwindcss from 'tailwindcss';
import autoprefixer from 'autoprefixer';

// The admin UI kit (resources/css/ui) is plain CSS with custom properties
// and imports no Tailwind. Its files must build exactly as written, so the
// Tailwind pass skips them; every other stylesheet goes through it as before.
const UI_KIT_CSS = /[\\/]resources[\\/]css[\\/]ui[\\/]/;

// The admin's own Tailwind build, loaded under the kit's frame for the page
// content that predates the kit.
const ADMIN_TAILWIND_CSS = /[\\/]resources[\\/]css[\\/]admin[\\/]tailwind\.css$/;

const tailwindOutsideUiKit = () => {
    const pack = tailwindcss();

    return {
        postcssPlugin: 'tailwindcss-outside-ui-kit',
        plugins: pack.plugins.map((plugin) => (root, result) => (
            UI_KIT_CSS.test(root.source?.input?.file ?? '') ? undefined : plugin(root, result)
        )),
    };
};

// In the admin's Tailwind build, every rule that names no class (the reset
// and the form-field defaults: element, attribute and universal selectors)
// applies only inside the .v-admin wrapper. :where() adds no specificity, so
// inside the wrapper those rules weigh exactly what they did before.
// Utilities all name a class and are left as they are.
const SCOPE = ':where(.v-admin)';
const DOCUMENT_ROOT = /^(html|:root|:host|body)(?=$|[\s:[>+~,])/;

const scopeAdminBase = () => ({
    postcssPlugin: 'scope-admin-tailwind-base',
    OnceExit(root) {
        if (! ADMIN_TAILWIND_CSS.test(root.source?.input?.file ?? '')) {
            return;
        }

        root.walkRules((rule) => {
            if (rule.parent?.type === 'atrule' && /keyframes$/i.test(rule.parent.name)) {
                return;
            }

            rule.selectors = rule.selectors.map((selector) => {
                const trimmed = selector.trim();
                if (/\.[A-Za-z_\\-]/.test(trimmed) || trimmed.startsWith('[x-cloak]')) {
                    return selector;
                }
                if (DOCUMENT_ROOT.test(trimmed)) {
                    return trimmed.replace(DOCUMENT_ROOT, SCOPE);
                }

                return `${SCOPE} ${trimmed}`;
            });
        });
    },
});
scopeAdminBase.postcss = true;

export default {
    plugins: [tailwindOutsideUiKit(), scopeAdminBase(), autoprefixer()],
};
