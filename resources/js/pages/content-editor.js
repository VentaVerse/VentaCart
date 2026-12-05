// The rich text editor on a content record (a store page, a blog post): TinyMCE takes over each
// textarea marked data-editor, whose value names the toolbar it gets ("page" or "post"). The kit's
// own description editor takes textarea[data-rich-text]; these fields keep TinyMCE, which keeps
// the tables, embeds and images these pages already hold.
//
// The editor lives outside the form's own input events, so it writes its HTML back into the
// textarea and raises input on the form on every edit; the dirty check and the leave guard see it.
// It tidies the HTML as it loads, and that tidied body counts as loaded, so opening the page does
// not mark the form changed. It takes the admin's light or dark look, and follows a change of mode.

const COMMON = {
    branding: false,
    promotion: false,
    license_key: 'gpl',
    relative_urls: false,
    remove_script_host: true,
};

const FONT = 'body { font-family: Archivo, ui-sans-serif, system-ui, sans-serif; font-size: 14px; } img { max-width: 100%; height: auto; }';

const PRESETS = {
    page: {
        height: 450,
        menubar: false,
        plugins: 'lists link autolink code table media',
        toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist | link table media | removeformat code',
    },
    post: {
        height: 600,
        menubar: 'file edit view insert format table',
        plugins: 'lists link autolink code table media image fullscreen',
        toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist | alignleft aligncenter alignright | link image media table | removeformat code fullscreen',
        image_advtab: true,
        image_dimensions: true,
        extended_valid_elements: 'iframe[src|width|height|name|align|frameborder|scrolling|allowfullscreen|allow|style|class]',
        sandbox_iframes: false,
        convert_unsafe_embeds: false,
        media_live_embeds: true,
    },
};

function isDark() {
    return document.documentElement.getAttribute('data-theme') === 'dark';
}

function start(field) {
    const form = field.form;
    const preset = PRESETS[field.getAttribute('data-editor')] || PRESETS.page;
    const dark = isDark();
    field.dataset.editorDark = dark ? '1' : '0';

    window.tinymce.init({
        ...COMMON,
        ...preset,
        target: field,
        skin: dark ? 'oxide-dark' : 'oxide',
        content_css: dark ? 'dark' : 'default',
        content_style: FONT,
        setup(editor) {
            editor.on('init', () => {
                editor.save();
                if (form && field.name) form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: field.name } }));
            });
            editor.on('input change undo redo', () => {
                editor.save();
                if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
            });
        },
    });
}

function startAll() {
    if (typeof window.tinymce === 'undefined') return;
    document.querySelectorAll('textarea[data-editor]').forEach(start);

    // A form posts what its textareas hold; the editor's last keystroke may not have synced yet.
    document.addEventListener('submit', () => window.tinymce.triggerSave(), true);

    // A change of light or dark mode draws the editor again in the new look, keeping its text.
    document.addEventListener('ui:theme', () => {
        const dark = isDark() ? '1' : '0';
        document.querySelectorAll('textarea[data-editor]').forEach((field) => {
            if (field.dataset.editorDark === dark) return;
            const editor = window.tinymce.get(field.id);
            if (editor) {
                editor.save();
                editor.remove();
            }
            start(field);
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startAll);
} else {
    startAll();
}
