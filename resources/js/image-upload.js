/**
 * Shrink large photos before a form uploads them.
 *
 * PHP rejects any file over `upload_max_filesize` (2 MB on our servers) and
 * drops the whole request over `post_max_size`, so a phone photo of a
 * signature or thumb impression used to fail with "failed to upload".
 * Mark a file input with `data-shrink-image` (optionally a size in KB,
 * default 400) and any chosen image above that size is redrawn as a JPEG of
 * at most 1600 px on its longest side before the form is submitted.
 */
const MAX_DIMENSION = 1600;
const DEFAULT_LIMIT_KB = 400;
const QUALITIES = [0.85, 0.75, 0.65, 0.5];

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Unreadable image'));
        };
        image.src = url;
    });
}

function toBlob(canvas, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
}

async function shrink(file, limitBytes) {
    if (!file.type.startsWith('image/') || file.size <= limitBytes) {
        return file;
    }

    const image = await loadImage(file);
    const scale = Math.min(1, MAX_DIMENSION / Math.max(image.naturalWidth, image.naturalHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(image.naturalWidth * scale);
    canvas.height = Math.round(image.naturalHeight * scale);

    const context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);

    let blob = null;
    for (const quality of QUALITIES) {
        blob = await toBlob(canvas, quality);
        if (blob && blob.size <= limitBytes) {
            break;
        }
    }

    if (!blob || blob.size >= file.size) {
        return file;
    }

    const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';

    return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
}

document.addEventListener('change', async (event) => {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.hasAttribute('data-shrink-image') || !input.files?.length) {
        return;
    }

    const limitBytes = (parseInt(input.dataset.shrinkImage, 10) || DEFAULT_LIMIT_KB) * 1024;
    const form = input.form;
    const submitButtons = form
        ? [...form.querySelectorAll('button[type="submit"], button:not([type])')].filter((button) => !button.disabled)
        : [];

    submitButtons.forEach((button) => (button.disabled = true));

    try {
        const files = await Promise.all([...input.files].map((file) => shrink(file, limitBytes).catch(() => file)));

        if (files.some((file, index) => file !== input.files[index])) {
            const transfer = new DataTransfer();
            files.forEach((file) => transfer.items.add(file));
            input.files = transfer.files;
        }
    } finally {
        submitButtons.forEach((button) => (button.disabled = false));
    }
});
