<?php
declare(strict_types=1);

/**
 * Safe image uploads plus WebP versions for fast pages.
 *
 * storeUpload() accepts only real JPEG, PNG or WebP images (checked from the
 * file contents, not the name), up to 8 MB and 8000 px, saves them under a
 * random name, then makes 480/800/1200 px WebP copies next to the original
 * (photo.jpg -> photo-480.webp ...). car_image_picture() and
 * car_image_srcset() pick those copies up automatically.
 */
final class ImageService
{
    public const WIDTHS = [480, 800, 1200];
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_PIXELS = 8000;

    public static function make(): self
    {
        return new self();
    }

    /**
     * Saves an uploaded image into public_html/$publicDir and returns its
     * public path (e.g. /assets/images/cars/car_abc.jpg), or null when the
     * file is missing or not an acceptable image. $error explains why.
     */
    public function storeUpload(array $file, string $publicDir, string $prefix, ?string &$error = null): ?string
    {
        $error = null;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            $error = 'The image could not be uploaded. Please try again.';
            return null;
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            $error = 'The image is larger than 8 MB. Please use a smaller photo.';
            return null;
        }
        $info = @getimagesize($file['tmp_name']);
        $ext = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($ext === null) {
            $error = 'Please upload a JPG, PNG or WebP image.';
            return null;
        }
        if ($info[0] > self::MAX_PIXELS || $info[1] > self::MAX_PIXELS) {
            $error = 'The image is too large (over 8000 pixels). Please resize it.';
            return null;
        }

        $publicDir = '/' . trim($publicDir, '/');
        $absDir = APP_ROOT . '/public_html' . $publicDir;
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            $error = 'The upload folder is not writable.';
            return null;
        }
        $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $absDir . '/' . $name)) {
            $error = 'The image could not be saved.';
            return null;
        }
        @chmod($absDir . '/' . $name, 0644);

        try {
            $this->makeVariants($absDir . '/' . $name);
        } catch (Throwable $e) {
            // The original still works; variants can be rebuilt with bin/optimize-images.php.
            error_log('[IMAGE VARIANTS] ' . $e->getMessage());
        }
        return $publicDir . '/' . $name;
    }

    /**
     * Writes name-480.webp, name-800.webp and name-1200.webp next to $absPath
     * (only widths smaller than or equal to the original). Returns how many
     * files were written; existing up-to-date copies are kept.
     */
    public function makeVariants(string $absPath, bool $force = false): int
    {
        if (!function_exists('imagewebp')) return 0;
        $info = @getimagesize($absPath);
        if ($info === false) return 0;
        [$srcWidth, $srcHeight, $type] = $info;

        $base = dirname($absPath) . '/' . pathinfo($absPath, PATHINFO_FILENAME);
        $todo = [];
        foreach (self::WIDTHS as $width) {
            if ($width > $srcWidth) continue;
            $target = $base . '-' . $width . '.webp';
            if (!$force && is_file($target) && filemtime($target) >= filemtime($absPath)) continue;
            $todo[$width] = $target;
        }
        if ($todo === []) return 0;

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absPath),
            IMAGETYPE_PNG => @imagecreatefrompng($absPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absPath) : false,
            default => false,
        };
        if ($source === false) return 0;
        if ($type === IMAGETYPE_JPEG) {
            $source = $this->applyExifOrientation($source, $absPath);
            $srcWidth = imagesx($source);
            $srcHeight = imagesy($source);
        }

        $written = 0;
        foreach ($todo as $width => $target) {
            if ($width > $srcWidth) continue;
            $height = max(1, (int) round($srcHeight * ($width / $srcWidth)));
            $canvas = imagecreatetruecolor($width, $height);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $srcWidth, $srcHeight);
            if (imagewebp($canvas, $target, 78)) {
                @chmod($target, 0644);
                $written++;
            }
            imagedestroy($canvas);
        }
        imagedestroy($source);
        return $written;
    }

    /** Removes an uploaded image and its WebP copies (only inside public_html/assets/images). */
    public function delete(?string $publicPath): void
    {
        $publicPath = trim((string) $publicPath);
        if ($publicPath === '' || !str_starts_with($publicPath, '/assets/images/')) return;
        $abs = realpath(APP_ROOT . '/public_html' . $publicPath);
        $root = realpath(APP_ROOT . '/public_html/assets/images');
        if ($abs === false || $root === false || !str_starts_with($abs, $root . DIRECTORY_SEPARATOR)) return;
        $base = dirname($abs) . '/' . pathinfo($abs, PATHINFO_FILENAME);
        foreach (self::WIDTHS as $w) @unlink($base . '-' . $w . '.webp');
        @unlink($abs);
    }

    /** Phone photos are often stored sideways with an EXIF rotation flag. */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($path);
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };
        if ($rotated instanceof \GdImage) {
            imagedestroy($image);
            return $rotated;
        }
        return $image;
    }
}
