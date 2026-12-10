export const ALLOWED_PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

const ALLOWED_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp']);

export function isSupportedPhotoFile(file) {
    if (!file) return false;
    if (file.type && ALLOWED_PHOTO_MIMES.includes(file.type.toLowerCase())) {
        return true;
    }
    const ext = (file.name || '').split('.').pop()?.toLowerCase() || '';
    return ALLOWED_EXTENSIONS.has(ext);
}

export function formatFileSize(bytes) {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function loadBitmapOrImage(file) {
    if (typeof createImageBitmap === 'function') {
        return createImageBitmap(file, { imageOrientation: 'from-image' })
            .then((bitmap) => ({
                source: bitmap,
                width: bitmap.width,
                height: bitmap.height,
                cleanup: () => bitmap.close?.(),
            }))
            .catch(() => loadViaHtmlImage(file));
    }
    return loadViaHtmlImage(file);
}

function loadViaHtmlImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            resolve({
                source: img,
                width: img.naturalWidth || img.width,
                height: img.naturalHeight || img.height,
                cleanup: () => URL.revokeObjectURL(url),
            });
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Could not decode image in browser.'));
        };
        img.src = url;
    });
}

function canvasToBlob(canvas, mime, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mime, quality);
    });
}

/**
 * Resize and compress a photograph client-side via HTML Canvas into WebP (max 1600px, quality ~0.80).
 * Falls back gracefully to the original validated file if browser WebP encoding fails.
 */
export async function optimizePhotoClient(file, options = {}) {
    const maxDim = options.maxDimension ?? 1600;
    const initialQuality = options.quality ?? 0.8;
    const targetMaxBytes = options.targetMaxBytes ?? 307_200;

    let loaded = null;
    const canvas = document.createElement('canvas');

    try {
        loaded = await loadBitmapOrImage(file);
        const srcW = loaded.width;
        const srcH = loaded.height;

        if (!srcW || !srcH) {
            throw new Error('Invalid image dimensions.');
        }

        let dstW = srcW;
        let dstH = srcH;
        if (srcW > maxDim || srcH > maxDim) {
            const ratio = Math.min(maxDim / srcW, maxDim / srcH);
            dstW = Math.max(1, Math.round(srcW * ratio));
            dstH = Math.max(1, Math.round(srcH * ratio));
        }

        canvas.width = dstW;
        canvas.height = dstH;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error('Canvas 2D context unavailable.');
        }

        ctx.drawImage(loaded.source, 0, 0, dstW, dstH);

        let blob = await canvasToBlob(canvas, 'image/webp', initialQuality);
        if (!blob || blob.type !== 'image/webp') {
            return {
                file,
                previewUrl: URL.createObjectURL(file),
                originalSize: file.size,
                optimizedSize: file.size,
                width: srcW,
                height: srcH,
                clientOptimized: false,
            };
        }

        if (blob.size > targetMaxBytes) {
            for (const q of [0.72, 0.65]) {
                const candidate = await canvasToBlob(canvas, 'image/webp', q);
                if (candidate && candidate.size < blob.size) {
                    blob = candidate;
                }
                if (blob.size <= targetMaxBytes) break;
            }
        }

        // If client-compressed WebP is larger than an already-small WebP original, keep original
        const finalBlob = file.type === 'image/webp' && file.size <= blob.size && srcW <= maxDim && srcH <= maxDim
            ? file
            : blob;

        const baseName = (file.name || 'photo').replace(/\.[^.]+$/, '') || 'photo';
        const outFile = finalBlob === file
            ? file
            : new File([finalBlob], `${baseName}.webp`, { type: 'image/webp', lastModified: Date.now() });

        return {
            file: outFile,
            previewUrl: URL.createObjectURL(outFile),
            originalSize: file.size,
            optimizedSize: outFile.size,
            width: dstW,
            height: dstH,
            clientOptimized: finalBlob !== file,
        };
    } catch {
        return {
            file,
            previewUrl: URL.createObjectURL(file),
            originalSize: file.size,
            optimizedSize: file.size,
            width: null,
            height: null,
            clientOptimized: false,
        };
    } finally {
        loaded?.cleanup?.();
        canvas.width = 0;
        canvas.height = 0;
    }
}
