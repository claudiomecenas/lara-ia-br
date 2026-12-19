// Pictures attached in the Chat: a phone camera photo can be 12 to 50 megapixels, which costs the
// upload and makes the server decode a huge bitmap only to shrink it to 1024px. Before going up,
// JPEG and PNG pictures whose longest side passes MAX_SIDE are redrawn at MAX_SIDE as JPEG. Anything
// else (PDF), or a picture the browser cannot decode (HEIC on some browsers), goes up untouched and
// the server decides.

const MAX_SIDE = 2048;
const QUALITY = 0.9;
const TYPES = ['image/jpeg', 'image/png'];

function jpegName(name) {
    const base = String(name || 'imagem').replace(/\.[^./\\]+$/, '');

    return (base === '' ? 'imagem' : base) + '.jpg';
}

async function decode(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch {
            // older browsers reject the options; try once more without them
            return await createImageBitmap(file);
        }
    }

    const url = URL.createObjectURL(file);

    try {
        const image = new Image();
        image.src = url;
        await image.decode();

        return image;
    } finally {
        URL.revokeObjectURL(url);
    }
}

window.laraShrinkImage = async function (file) {
    if (!file || !TYPES.includes(file.type)) {
        return file;
    }

    let image;

    try {
        image = await decode(file);
    } catch {
        return file;
    }

    try {
        const width = image.width;
        const height = image.height;
        const longest = Math.max(width, height);

        if (!longest || longest <= MAX_SIDE) {
            return file;
        }

        const scale = MAX_SIDE / longest;
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        // A transparent PNG becomes JPEG: white behind it, as the server does.
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));

        return blob ? new File([blob], jpegName(file.name), { type: 'image/jpeg' }) : file;
    } catch {
        return file;
    } finally {
        image.close?.();
    }
};
