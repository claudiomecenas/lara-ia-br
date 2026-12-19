// The first page of a PDF as a small picture, for the Chat: in the files waiting to go and in the
// message bubbles. Everything comes from our own build, nothing from another site: the library is
// only downloaded when the first thumbnail is asked for, and its worker is a file of the build
// (imported by URL). No character maps or standard fonts are configured: a thumbnail may miss an
// unusual letter, which is accepted. This entry itself stays tiny, since every page of the panel
// loads it.
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

let library = null;

// address -> Promise<{ url, pages }>: a redraw of the thread never downloads the same PDF again.
const cache = new Map();

function load() {
    library ??= import('pdfjs-dist')
        .then((pdfjs) => {
            pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

            return pdfjs;
        })
        .catch((error) => {
            // The next thumbnail tries again.
            library = null;

            throw error;
        });

    return library;
}

async function draw(source, width) {
    const pdfjs = await load();
    const params = typeof source === 'string' ? { url: source } : { data: new Uint8Array(await source.arrayBuffer()) };
    const task = pdfjs.getDocument(params);

    try {
        const pdf = await task.promise;
        const page = await pdf.getPage(1);
        const scale = (width / page.getViewport({ scale: 1 }).width) * Math.min(window.devicePixelRatio || 1, 2);
        const viewport = page.getViewport({ scale });
        const canvas = document.createElement('canvas');

        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);

        await page.render({ canvas, viewport }).promise;

        const blob = await new Promise((resolve, reject) => {
            canvas.toBlob((result) => (result ? resolve(result) : reject(new Error('Miniatura vazia.'))), 'image/jpeg', 0.8);
        });

        return { url: URL.createObjectURL(blob), pages: pdf.numPages };
    } finally {
        // Lets the document and its worker go; a failure here changes nothing for the thumbnail.
        task.destroy().catch(() => {});
    }
}

/**
 * The first page of `source` (a File/Blob, or the address of a PDF of our own origin), `width` CSS
 * pixels wide, as `{ url, pages }`: `url` is a JPEG `blob:` address. For an address the result is
 * kept and shared; for a file the caller revokes the `blob:` when it no longer shows it. Rejects
 * when the PDF cannot be read (password, broken file, network).
 */
function thumbnail(source, { width = 160 } = {}) {
    if (typeof source !== 'string') return draw(source, width);

    const key = source + '#' + width;

    if (! cache.has(key)) {
        const result = draw(source, width);

        cache.set(key, result);
        // A failure is not kept: the next time the bubble shows, it tries again.
        result.catch(() => cache.delete(key));
    }

    return cache.get(key);
}

window.laraPdf = { thumbnail };
