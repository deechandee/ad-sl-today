<?php
declare(strict_types=1);

const MAX_AD_IMAGES = 3;
// The web app compresses photos before uploading; this cap is only a safety net.
const MAX_AD_IMAGE_BYTES = 10 * 1024 * 1024;
const MSG_IMAGE_TOO_BIG = 'ඡායාරූපය ඉතා විශාලයි (උපරිම 10MB). (Image is larger than 10MB.)';
const MSG_TOO_MANY_IMAGES = 'උපරිම ඡායාරූප 3ක් උඩුගත කළ හැක. (Maximum 3 images allowed.)';
const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

function uploads_dir(): string
{
    $dir = ADSL_WEBROOT . '/uploads/ads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/** Flattens $_FILES[$field] (single or array style) into a list of file entries. */
function uploaded_files(string $field = 'images'): array
{
    $raw = $_FILES[$field] ?? null;
    if (!$raw) {
        return [];
    }
    $files = [];
    if (is_array($raw['name'])) {
        foreach (array_keys($raw['name']) as $i) {
            $files[] = [
                'name' => $raw['name'][$i], 'tmp_name' => $raw['tmp_name'][$i],
                'size' => $raw['size'][$i], 'error' => $raw['error'][$i],
            ];
        }
    } else {
        $files[] = $raw;
    }
    return array_values(array_filter($files, fn ($f) => $f['error'] !== UPLOAD_ERR_NO_FILE));
}

/**
 * Validates and stores the uploaded ad images (max 3, 10MB safety cap each, JPEG/PNG/WEBP/GIF).
 * Returns web paths like "/uploads/ads/<file>.jpg". Throws HttpError on any problem,
 * leaving nothing on disk.
 */
function store_ad_images(string $field = 'images', int $max = MAX_AD_IMAGES): array
{
    $files = uploaded_files($field);
    if (count($files) > $max) {
        throw new HttpError(400, MSG_TOO_MANY_IMAGES);
    }
    foreach ($files as $f) {
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > MAX_AD_IMAGE_BYTES) {
            throw new HttpError(400, MSG_IMAGE_TOO_BIG);
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            throw new HttpError(400, 'Image upload failed. Please try again.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!isset(IMAGE_TYPES[$mime])) {
            throw new HttpError(400, 'Only JPEG, PNG, WEBP or GIF image files are allowed');
        }
    }

    $saved = [];
    foreach ($files as $f) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $name = (int) (microtime(true) * 1000) . '-' . bin2hex(random_bytes(6)) . '.' . IMAGE_TYPES[$mime];
        if (!move_uploaded_file($f['tmp_name'], uploads_dir() . '/' . $name)) {
            delete_image_files($saved);
            throw new HttpError(500, 'Could not save the uploaded image.');
        }
        $saved[] = '/uploads/ads/' . $name;
    }
    return $saved;
}

/** Best-effort delete of image files given their stored web paths. */
function delete_image_files(array $paths): void
{
    foreach (array_unique($paths) as $path) {
        $file = uploads_dir() . '/' . basename((string) $path);
        if (basename((string) $path) !== '' && is_file($file)) {
            @unlink($file);
        }
    }
}
