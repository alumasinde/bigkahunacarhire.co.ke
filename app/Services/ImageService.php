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
    /** Uploaded originals are shrunk to this width; plenty for any screen. */
    private const MAX_ORIGINAL = 2000;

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
            $this->optimizeUpload($absDir . '/' . $name);
        } catch (Throwable $e) {
            // The original still works; variants can be rebuilt with bin/optimize-images.php.
            error_log('[IMAGE OPTIMIZE] ' . $e->getMessage());
        }
        return $publicDir . '/' . $name;
    }

    /**
     * Runs once per new upload: reads the photo a single time, turns it the
     * right way up, shrinks it to at most MAX_ORIGINAL px wide (a 12 MP phone
     * photo goes from ~4 MB to ~400 KB and loses its EXIF/GPS data), saves
     * it, then makes the WebP sizes from that smaller copy.
     */
    public function optimizeUpload(string $absPath): int
    {
        self::prepareResources();
        $info = @getimagesize($absPath);
        if ($info === false) return 0;
        $image = $this->load($absPath, $info[2]);
        if ($image === false) return 0;

        $rotated = false;
        if ($info[2] === IMAGETYPE_JPEG) {
            [$image, $rotated] = $this->applyExifOrientation($image, $absPath);
        }
        $resized = false;
        if (imagesx($image) > self::MAX_ORIGINAL) {
            // Fast bilinear scaling for this first big step (5x quicker than
            // resampling a 12 MP photo); the final sizes use full resampling.
            $smaller = $info[2] === IMAGETYPE_PNG ? false : imagescale($image, self::MAX_ORIGINAL, -1, IMG_BILINEAR_FIXED);
            if (!$smaller instanceof \GdImage) $smaller = $this->resize($image, self::MAX_ORIGINAL);
            imagedestroy($image);
            $image = $smaller;
            $resized = true;
        }
        if ($resized || $rotated) {
            $ok = match ($info[2]) {
                IMAGETYPE_JPEG => imagejpeg($image, $absPath, 85),
                IMAGETYPE_PNG => imagepng($image, $absPath, 6),
                IMAGETYPE_WEBP => imagewebp($image, $absPath, 85),
                default => false,
            };
            if ($ok) {
                clearstatcache(true, $absPath);
                @chmod($absPath, 0644);
            }
        }
        $written = $this->writeVariants($image, $absPath, self::WIDTHS);
        imagedestroy($image);
        return $written;
    }

    /**
     * Writes name-480.webp, name-800.webp and name-1200.webp next to $absPath
     * (only widths smaller than or equal to the original). Returns how many
     * files were written; existing up-to-date copies are kept. Used by
     * bin/optimize-images.php for photos that were copied in by hand.
     */
    public function makeVariants(string $absPath, bool $force = false): int
    {
        if (!function_exists('imagewebp')) return 0;
        $info = @getimagesize($absPath);
        if ($info === false) return 0;

        $todo = [];
        foreach (self::WIDTHS as $width) {
            if ($width > $info[0] && $width > $info[1]) continue;
            $target = $this->variantPath($absPath, $width);
            if (!$force && is_file($target) && filemtime($target) >= filemtime($absPath)) continue;
            $todo[] = $width;
        }
        if ($todo === []) return 0;

        self::prepareResources();
        $image = $this->load($absPath, $info[2]);
        if ($image === false) return 0;
        if ($info[2] === IMAGETYPE_JPEG) {
            [$image] = $this->applyExifOrientation($image, $absPath);
        }
        $written = $this->writeVariants($image, $absPath, $todo);
        imagedestroy($image);
        return $written;
    }

    /**
     * Makes each WebP size from the next larger one (1200 -> 800 -> 480), which
     * is much faster and lighter than resizing the full photo three times.
     */
    private function writeVariants(\GdImage $image, string $absPath, array $widths): int
    {
        if (!function_exists('imagewebp')) return 0;
        rsort($widths);
        $written = 0;
        $source = $image;
        foreach ($widths as $width) {
            if ($width > imagesx($source)) continue;
            $canvas = $this->resize($source, $width);
            if (imagewebp($canvas, $this->variantPath($absPath, $width), 78)) {
                @chmod($this->variantPath($absPath, $width), 0644);
                $written++;
            }
            if ($source !== $image) imagedestroy($source);
            $source = $canvas;
        }
        if ($source !== $image) imagedestroy($source);
        return $written;
    }

    private function resize(\GdImage $source, int $width): \GdImage
    {
        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);
        $height = max(1, (int) round($srcHeight * ($width / $srcWidth)));
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $srcWidth, $srcHeight);
        return $canvas;
    }

    private function load(string $absPath, int $type): \GdImage|false
    {
        return match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absPath),
            IMAGETYPE_PNG => @imagecreatefrompng($absPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absPath) : false,
            default => false,
        };
    }

    private function variantPath(string $absPath, int $width): string
    {
        return dirname($absPath) . '/' . pathinfo($absPath, PATHINFO_FILENAME) . '-' . $width . '.webp';
    }

    /**
     * A full-size phone photo needs ~100 MB while it is processed, and a save
     * with several photos can pass the usual 30 s limit on shared hosting.
     * Raise both for this request (hosts that forbid it simply keep theirs).
     */
    private static function prepareResources(): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit !== '-1') {
            $bytes = (int) $limit;
            $unit = strtoupper(substr($limit, -1));
            $bytes *= match ($unit) { 'G' => 1073741824, 'M' => 1048576, 'K' => 1024, default => 1 };
            if ($bytes < 256 * 1048576) @ini_set('memory_limit', '256M');
        }
        if (function_exists('set_time_limit')) @set_time_limit(60);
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

    /**
     * Phone photos are often stored sideways with an EXIF rotation flag.
     * @return array{0:\GdImage,1:bool} the upright image and whether it was turned
     */
    private function applyExifOrientation(\GdImage $image, string $path): array
    {
        if (!function_exists('exif_read_data')) return [$image, false];
        $exif = @exif_read_data($path);
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };
        if ($rotated instanceof \GdImage) {
            imagedestroy($image);
            return [$rotated, true];
        }
        return [$image, false];
    }
}
