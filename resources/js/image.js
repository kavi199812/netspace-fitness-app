// Shrinks a phone photo before upload: a 12 MP camera shot is ~4 MB, but the model only needs
// ~1280 px on the long side. Smaller uploads are faster on mobile data and cheaper per scan.

async function decode(file) {
    try {
        return await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        return await createImageBitmap(file); // older browsers: no options support
    }
}

/**
 * Picks `count` still frames from a short video (at 20%, 50% and 80% of its length) as JPEG blobs.
 * The video itself never leaves the phone: the AI only needs a few pictures of the machine.
 */
export async function framesFromVideo(file, count = 3, maxSide = 1280, quality = 0.82) {
    const url = URL.createObjectURL(file);
    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    video.preload = 'auto';
    video.src = url;

    const once = (event) =>
        new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(new Error('timeout')), 15000);
            video.addEventListener(event, () => { clearTimeout(timer); resolve(); }, { once: true });
            video.addEventListener('error', () => { clearTimeout(timer); reject(new Error('error')); }, { once: true });
        });

    try {
        await once('loadeddata');

        const duration = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 0;
        const scale = Math.min(1, maxSide / Math.max(video.videoWidth || 1, video.videoHeight || 1));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
        canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
        const frames = [];

        for (let i = 0; i < count; i++) {
            const at = duration ? duration * (0.2 + (0.6 * i) / Math.max(count - 1, 1)) : 0;
            const seeked = once('seeked');
            video.currentTime = at;
            await seeked;

            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            frames.push(await new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('blob'))), 'image/jpeg', quality)));
        }

        return frames;
    } catch {
        throw new Error('Could not read that video. Please try photos instead.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

export async function compressImage(file, maxSide = 1280, quality = 0.82) {
    let bitmap;

    try {
        bitmap = await decode(file);
    } catch {
        throw new Error('Could not read that photo. Please try a different one.');
    }

    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) => (blob ? resolve(blob) : reject(new Error('Could not process the photo.'))),
            'image/jpeg',
            quality,
        );
    });
}
