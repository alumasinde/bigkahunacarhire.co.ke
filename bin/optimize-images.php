<?php
declare(strict_types=1);

/**
 * Makes the 480/800/1200 px WebP copies of every car photo and guide cover
 * so pages can serve small images to phones. New uploads get them
 * automatically; run this after copying photos in by hand (FTP, restore).
 *
 *   php bin/optimize-images.php            only missing or out-of-date copies
 *   php bin/optimize-images.php --force    rebuild every copy
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/app/Services/ImageService.php';

if (!function_exists('imagewebp')) {
    fwrite(STDERR, "GD with WebP support is required.\n");
    exit(1);
}

$force = in_array('--force', $argv, true);
$service = ImageService::make();
$widths = implode('|', ImageService::WIDTHS);
$created = 0;
$checked = 0;
$failed = 0;

foreach (['cars', 'guides'] as $folder) {
    foreach (glob(APP_ROOT . '/public_html/assets/images/' . $folder . '/*') ?: [] as $file) {
        $name = basename($file);
        if (!preg_match('/\.(jpe?g|png|webp)$/i', $name) || preg_match('/-(' . $widths . ')\.webp$/i', $name)) {
            continue; // not an image, or one of the generated copies
        }
        $checked++;
        if (@getimagesize($file) === false) {
            $failed++;
            echo "  could not read {$folder}/{$name}\n";
            continue;
        }
        $made = $service->makeVariants($file, $force);
        if ($made > 0) {
            $created += $made;
            echo "  {$folder}/{$name}: {$made} WebP copies\n";
        }
    }
}

printf("\nChecked %d photos, created %d WebP copies, %d unreadable.\n", $checked, $created, $failed);
exit($failed > 0 ? 1 : 0);
