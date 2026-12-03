import tailwindcss from 'tailwindcss';
import autoprefixer from 'autoprefixer';

// The admin UI kit (resources/css/ui) is plain CSS with custom properties
// and imports no Tailwind. Its files must build exactly as written, so the
// Tailwind pass skips them; every other stylesheet goes through it as before.
const UI_KIT_CSS = /[\\/]resources[\\/]css[\\/]ui[\\/]/;

const tailwindOutsideUiKit = () => {
    const pack = tailwindcss();

    return {
        postcssPlugin: 'tailwindcss-outside-ui-kit',
        plugins: pack.plugins.map((plugin) => (root, result) => (
            UI_KIT_CSS.test(root.source?.input?.file ?? '') ? undefined : plugin(root, result)
        )),
    };
};

export default {
    plugins: [tailwindOutsideUiKit(), autoprefixer()],
};
