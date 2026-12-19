// The emoji panel of the Chat's message field: the `emoji-picker-element` web component, in
// Portuguese. Everything comes from our own build, nothing from a CDN: the emoji data is shipped by
// Vite as its own asset (imported by URL) and the library is only downloaded when a panel first
// opens. This entry itself stays tiny, since every page of the panel loads it.
import dataUrl from 'emoji-picker-element-data/pt/cldr/data.json?url';

let library = null;

// host element -> { picker, onPick }
const mounted = new WeakMap();
const pickers = new Set();
let themeObserver = null;

function load() {
    library ??= Promise.all([import('emoji-picker-element'), import('emoji-picker-element/i18n/pt_BR.js')])
        .then(([picker, i18n]) => ({ Picker: picker.Picker, i18n: i18n.default }))
        .catch((error) => {
            // The next opening tries again.
            library = null;

            throw error;
        });

    return library;
}

function applyTheme(picker) {
    const dark = document.documentElement.classList.contains('dark');

    picker.classList.toggle('dark', dark);
    picker.classList.toggle('light', ! dark);
}

function watchTheme() {
    if (themeObserver) return;

    themeObserver = new MutationObserver(() => {
        for (const picker of pickers) {
            if (picker.isConnected) {
                applyTheme(picker);
            } else {
                pickers.delete(picker);
            }
        }
    });
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
}

// The look of the picker. Its inside is a shadow tree of its own: only these variables reach it. The
// panel around it already has the border and the rounded corners, and the highlight is the brand's
// primary colour (the colour variables come from the panel's theme). The height gives way on a short
// screen, so the panel never grows past the room above the field.
const STYLE = `
    emoji-picker {
        --num-columns: 8;
        --border-size: 0;
        --background: transparent;
        --button-hover-background: var(--color-gray-100);
        --button-active-background: var(--color-gray-200);
        --category-font-color: var(--color-gray-500);
        --category-font-size: 0.75rem;
        --indicator-color: var(--color-primary-600);
        --outline-color: var(--color-primary-600);
        --input-border-color: var(--color-gray-300);
        --input-font-color: var(--color-gray-950);
        --input-font-size: 0.875rem;
        --input-placeholder-color: var(--color-gray-400);
        height: min(22rem, max(11rem, calc(100dvh - 26rem)));
    }

    emoji-picker.dark {
        --button-hover-background: rgb(255 255 255 / 0.1);
        --button-active-background: rgb(255 255 255 / 0.2);
        --category-font-color: var(--color-gray-400);
        --indicator-color: var(--color-primary-400);
        --outline-color: var(--color-primary-400);
        --input-border-color: rgb(255 255 255 / 0.2);
        --input-font-color: #fff;
        --input-placeholder-color: var(--color-gray-500);
    }
`;

function build(host, Picker, i18n, onPick) {
    const picker = new Picker({ locale: 'pt', dataSource: dataUrl, i18n });
    const entry = { picker, onPick, failed: false };

    // Also as attributes: a copy of the element only inherits attributes, and without them it would
    // fetch the library's default data from a CDN.
    picker.setAttribute('locale', 'pt');
    picker.setAttribute('data-source', dataUrl);

    // The row of most used emojis of the library lives in the browser; ours ("Recentes") is the
    // person's, kept by the server, and is drawn by the field above the picker.
    const hideFavorites = document.createElement('style');
    hideFavorites.textContent = '.favorites { display: none }';
    picker.shadowRoot.appendChild(hideFavorites);

    picker.addEventListener('emoji-click', (event) => {
        const emoji = event.detail?.unicode;

        if (emoji) entry.onPick(emoji);
    });

    // The emoji data could not be loaded (offline, a file gone after a deploy): the picker says so
    // and stays as it is; the next opening builds another one, which tries again. The database of
    // the picker is created one microtask after the picker.
    Promise.resolve()
        .then(() => picker.database.ready())
        .catch(() => {
            entry.failed = true;
        });

    applyTheme(picker);
    pickers.add(picker);
    watchTheme();
    mounted.set(host, entry);

    // The picker lives in a shadow tree of the host. Livewire copies the thread to redraw it, and a
    // copied picker would open its own database and ask for the emoji data on every redraw; a shadow
    // tree is not copied.
    const root = host.shadowRoot ?? host.attachShadow({ mode: 'open' });
    const look = document.createElement('style');
    look.textContent = STYLE;
    root.replaceChildren(look, picker);
}

/**
 * Put the picker inside `host` (once) and call `onPick(emoji)` for each emoji chosen, already with
 * the skin tone. Rejects when the library cannot be loaded, leaving the host as it was.
 */
async function mount(host, onPick) {
    const existing = mounted.get(host);

    if (existing && ! existing.failed) {
        existing.onPick = onPick;

        return;
    }

    const { Picker, i18n } = await load();
    const current = mounted.get(host);

    // Two openings in a row wait for the same download: only the first one builds the picker.
    if (current && ! current.failed) {
        current.onPick = onPick;

        return;
    }

    if (current) pickers.delete(current.picker);

    build(host, Picker, i18n, onPick);
}

/**
 * `value` with the range [start, end) replaced by `emoji`, and where the caret goes after it
 * (UTF-16 units, as `setSelectionRange` takes).
 */
function splice(value, start, end, emoji) {
    const text = String(value ?? '');
    const from = Math.max(0, Math.min(Number.isInteger(start) ? start : text.length, text.length));
    const to = Math.max(from, Math.min(Number.isInteger(end) ? end : from, text.length));

    return { value: text.slice(0, from) + emoji + text.slice(to), caret: from + emoji.length };
}

window.laraEmoji = { mount, splice };
