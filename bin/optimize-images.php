<?php
declare(strict_types=1);

/**
 * Generates responsive WebP derivatives (480/800/1200 px wide) for the
 * car photos so pages can use <picture> + srcset instead of shipping
 * 200-270 KB originals to phones. Originals stay as the JPEG fallback.
 *
 *   php bin/optimize-images.php
 */

$root = dirname(__DIR__);
$dir = $root . '/public_html/assets/images/cars';

if (!function_exists('imagewebp')) {
    fwrite(STDERR, "GD with WebP support is required.\n");
    exit(1);
}

$widths = [480, 800, 1200];
$created = 0;
$skipped = 0;
$failed = 0;

foreach (glob($dir . '/*') as $file) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        continue;
    }

    $info = getimagesize($file);
    if ($info === false) {
        $failed++;
        continue;
    }

    [$srcWidth, $srcHeight, $type] = $info;

    $source = match ($type) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($file),
        IMAGETYPE_PNG  => imagecreatefrompng($file),
        default        => false,
    };

    if ($source === false) {
        $failed++;
        continue;
    }

    $base = $dir . '/' . pathinfo($file, PATHINFO_FILENAME);

    foreach ($widths as $width) {
        if ($width > $srcWidth) {
            continue;
        }

        $target = $base . '-' . $width . '.webp';
        if (is_file($target) && filemtime($target) >= filemtime($file)) {
            $skipped++;
            continue;
        }

        $height = (int) round($srcHeight * ($width / $srcWidth));
        $canvas = imagecreatetruecolor($width, $height);

        if ($type === IMAGETYPE_PNG) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $srcWidth, $srcHeight);
        imagewebp($canvas, $target, 78);
        imagedestroy($canvas);

        if (is_file($target)) {
            $created++;
            printf("  %s (%d KB)\n", basename($target), (int) round(filesize($target) / 1024));
        } else {
            $failed++;
        }
    }

    imagedestroy($source);
}

printf("\nCreated %d, skipped %d, failed %d\n", $created, $skipped, $failed);
