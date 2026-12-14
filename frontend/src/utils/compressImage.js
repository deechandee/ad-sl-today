// Shrinks a picked photo in the browser before it is uploaded, so users can
// choose any size/quality of picture and the server only receives a small,
// web-friendly copy. Re-encoding also drops camera metadata (GPS location etc).

const MAX_DIMENSION = 1600; // longest edge, in pixels
const MIN_DIMENSION = 800; // never shrink below this to chase the size target
const TARGET_BYTES = 500 * 1024;
const QUALITY_STEPS = [0.85, 0.78, 0.7];
// Small GIFs are sent untouched so they stay animated; bigger ones are
// flattened to a single JPEG frame like any other photo.
const KEEP_GIF_BYTES = 2 * 1024 * 1024;

function loadImage(url) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('unreadable image'));
    img.src = url;
  });
}

function drawScaled(img, maxDimension) {
  const scale = Math.min(1, maxDimension / Math.max(img.naturalWidth, img.naturalHeight));
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
  canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
  const ctx = canvas.getContext('2d');
  // JPEG has no transparency — paint white first so clear areas don't turn black.
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  ctx.imageSmoothingQuality = 'high';
  ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
  return canvas;
}

function toJpeg(canvas, quality) {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('encode failed'))), 'image/jpeg', quality);
  });
}

/**
 * Returns an optimised copy of `file` (normally a JPEG under ~500KB).
 * Rejects if the browser cannot decode the file as an image.
 */
export async function compressImage(file) {
  if (file.type === 'image/gif' && file.size <= KEEP_GIF_BYTES) return file;

  const url = URL.createObjectURL(file);
  try {
    const img = await loadImage(url);
    let dimension = MAX_DIMENSION;
    let blob;
    for (;;) {
      const canvas = drawScaled(img, dimension);
      for (const quality of QUALITY_STEPS) {
        blob = await toJpeg(canvas, quality);
        if (blob.size <= TARGET_BYTES) break;
      }
      if (blob.size <= TARGET_BYTES || dimension <= MIN_DIMENSION) break;
      dimension = Math.max(MIN_DIMENSION, Math.round(dimension * 0.8));
    }
    const name = `${file.name.replace(/\.[^.]+$/, '') || 'photo'}.jpg`;
    return new File([blob], name, { type: 'image/jpeg' });
  } finally {
    URL.revokeObjectURL(url);
  }
}
