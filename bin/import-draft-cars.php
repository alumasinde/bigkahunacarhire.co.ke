<?php
declare(strict_types=1);

/**
 * bin/import-draft-cars.php — One-time import of new fleet vehicles as DRAFTS.
 *
 * Not a migration: it only runs when you run it by hand. It is safe to run
 * more than once: a car whose web address (slug) already exists is skipped,
 * so cars you have already imported, edited or published are never touched.
 *
 * Every car is created with status "draft", so nothing appears on the
 * website until you add photos, check the price and set it to Available in
 * Admin -> Cars. Prices are starting estimates: review them before publishing.
 *
 * Needs migration 031 (draft status) first: php bin/migrate.php
 *
 * Usage:
 *   php bin/import-draft-cars.php --dry-run   # show what would be added
 *   php bin/import-draft-cars.php             # add the cars
 */

if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Services/CarService.php';

$dryRun = in_array('--dry-run', $argv, true);
$db = Database::connection();
$db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

$hasDraft = (string) $db->query(
    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'status'"
)->fetchColumn();
if (!str_contains($hasDraft, "'draft'")) {
    fwrite(STDERR, "The draft status is missing. Run `php bin/migrate.php` first (migration 031).\n");
    exit(1);
}

$cars = [
    [
        'name' => 'Toyota Axio', 'category' => 'Economy', 'brand' => 'Toyota', 'model' => 'Axio', 'year' => 2016,
        'pricing_mode' => 'fixed', 'price_per_day' => 4000,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 5, 'doors' => 4, 'featured' => 0,
        'description' => "The Toyota Axio is a fuel-efficient, reliable sedan that's easy to drive and park, ideal for city errands, airport runs and business trips around Nairobi. It offers a comfortable ride, air conditioning and a practical boot for luggage.",
        'meta_title' => 'Toyota Axio Hire Nairobi | Big Kahuna Car Hire',
        'meta_description' => 'Hire a fuel-efficient Toyota Axio in Nairobi for city errands, airport transfers and business trips. Five seats, automatic, affordable daily rates.',
    ],
    [
        'name' => 'Toyota Allion', 'category' => 'Economy', 'brand' => 'Toyota', 'model' => 'Allion', 'year' => 2016,
        'pricing_mode' => 'fixed', 'price_per_day' => 5000,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 5, 'doors' => 4, 'featured' => 0,
        'description' => 'The Toyota Allion is a roomy, comfortable executive sedan with a smooth ride and low running costs. A great choice for business travel, family outings and longer drives between towns.',
        'meta_title' => 'Toyota Allion Hire Kenya | Big Kahuna Car Hire',
        'meta_description' => 'Rent a comfortable Toyota Allion sedan in Kenya for business travel, family outings and long drives. Five seats, automatic transmission, low fuel use.',
    ],
    [
        'name' => 'Toyota Alphard', 'category' => 'Luxury', 'brand' => 'Toyota', 'model' => 'Alphard', 'year' => 2018,
        'pricing_mode' => 'fixed', 'price_per_day' => 18000,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 7, 'doors' => 5, 'featured' => 1,
        'description' => 'The Toyota Alphard is a premium luxury MPV with spacious captain seats, power sliding doors and a quiet, refined cabin. Perfect for VIP transfers, weddings, corporate guests and family travel in style.',
        'meta_title' => 'Toyota Alphard Hire Nairobi | Big Kahuna Car Hire',
        'meta_description' => 'Hire a luxury Toyota Alphard in Nairobi for VIP transfers, weddings and corporate travel. Seven seats, captain chairs, chauffeur available.',
    ],
    [
        'name' => 'Toyota Vanguard', 'category' => 'SUV', 'brand' => 'Toyota', 'model' => 'Vanguard', 'year' => 2013,
        'pricing_mode' => 'fixed', 'price_per_day' => 7500,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 7, 'doors' => 5, 'featured' => 0,
        'description' => 'The Toyota Vanguard is a versatile seven-seater SUV with good ground clearance, making it ideal for family trips, upcountry roads and weekend getaways. Comfortable, practical and dependable.',
        'meta_title' => 'Toyota Vanguard Hire Kenya | Big Kahuna Car Hire',
        'meta_description' => 'Rent a Toyota Vanguard 7-seater SUV in Kenya for family trips, upcountry roads and weekend getaways. Automatic, spacious and dependable.',
    ],
    [
        'name' => 'Toyota Voxy', 'category' => 'Van & Minibus', 'brand' => 'Toyota', 'model' => 'Voxy', 'year' => 2016,
        'pricing_mode' => 'fixed', 'price_per_day' => 7000,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 8, 'doors' => 5, 'featured' => 0,
        'description' => 'The Toyota Voxy is a practical eight-seater family van with sliding doors and flexible seating. Ideal for group outings, school runs, airport pickups and family holidays with luggage.',
        'meta_title' => 'Toyota Voxy Hire Nairobi | Big Kahuna Car Hire',
        'meta_description' => 'Hire a Toyota Voxy 8-seater van in Nairobi for family holidays, group outings and airport pickups. Sliding doors, automatic, room for luggage.',
    ],
    [
        'name' => 'Toyota Vellfire', 'category' => 'Luxury', 'brand' => 'Toyota', 'model' => 'Vellfire', 'year' => 2018,
        'pricing_mode' => 'fixed', 'price_per_day' => 20000,
        'transmission' => 'automatic', 'fuel_type' => 'petrol', 'seats' => 7, 'doors' => 5, 'featured' => 1,
        'description' => 'The Toyota Vellfire is a bold, high-end executive MPV with reclining captain seats, ambient lighting and a whisper-quiet cabin. Made for VIP guests, wedding parties and executive airport transfers.',
        'meta_title' => 'Toyota Vellfire Hire Kenya | Big Kahuna Car Hire',
        'meta_description' => 'Rent a Toyota Vellfire executive MPV in Kenya for VIP guests, weddings and airport transfers. Seven seats, reclining captain chairs, chauffeur option.',
    ],
    [
        'name' => 'Toyota HiAce Van', 'category' => 'Van & Minibus', 'brand' => 'Toyota', 'model' => 'HiAce', 'year' => 2017,
        // Group transport is usually quoted per trip; the daily price is an internal guide only.
        'pricing_mode' => 'quote', 'price_per_day' => 9000,
        'transmission' => 'manual', 'fuel_type' => 'diesel', 'seats' => 14, 'doors' => 4, 'featured' => 0,
        'description' => 'The Toyota HiAce is a dependable 14-seater van for group transport, staff shuttles, church and school trips, and safari groups. Diesel-powered with plenty of room for passengers and luggage.',
        'meta_title' => 'Toyota HiAce Van Hire Nairobi | Big Kahuna Car Hire',
        'meta_description' => 'Hire a Toyota HiAce 14-seater van in Nairobi for group travel, staff shuttles, school trips and safaris. Diesel, spacious, driver available.',
    ],
];

$categoryIds = [];
foreach ($db->query('SELECT id, name FROM car_categories')->fetchAll() as $row) {
    $categoryIds[strtolower($row['name'])] = (int) $row['id'];
}

$service = CarService::make();
$slugExists = $db->prepare('SELECT id, status FROM cars WHERE slug = :slug LIMIT 1');
$added = 0;
$skipped = 0;

echo ($dryRun ? "DRY RUN — nothing will be saved.\n" : '') . "Importing " . count($cars) . " cars as drafts...\n";

foreach ($cars as $car) {
    $slug = slugify($car['name']);
    $slugExists->execute([':slug' => $slug]);
    $existing = $slugExists->fetch();
    if ($existing) {
        echo "  skip   {$car['name']} (already exists as #{$existing['id']}, status {$existing['status']})\n";
        $skipped++;
        continue;
    }

    $categoryId = $categoryIds[strtolower($car['category'])] ?? null;
    if ($categoryId === null) {
        echo "  note   {$car['name']}: category '{$car['category']}' not found, saved without a category\n";
    }

    if ($dryRun) {
        echo "  would add {$car['name']} (/fleet/{$slug})\n";
        $added++;
        continue;
    }

    $id = $service->create([
        'category_id'           => $categoryId,
        'name'                  => $car['name'],
        'slug'                  => $slug,
        'brand'                 => $car['brand'],
        'model'                 => $car['model'],
        'year'                  => $car['year'],
        'transmission'          => $car['transmission'],
        'fuel_type'             => $car['fuel_type'],
        'seats'                 => $car['seats'],
        'doors'                 => $car['doors'],
        'price_per_day'         => $car['price_per_day'],
        'pricing_mode'          => $car['pricing_mode'],
        'chauffeur_fee_per_day' => '',
        'plate_number'          => null,
        'location'              => 'Nairobi',
        'description'           => $car['description'],
        'image_path'            => null,
        'status'                => 'draft',
        'featured'              => $car['featured'],
        'meta_title'            => $car['meta_title'],
        'meta_description'      => $car['meta_description'],
    ]);
    echo "  added  {$car['name']} as draft #{$id} (/fleet/{$slug})\n";
    $added++;
}

echo ($dryRun ? "Would add" : "Added") . " {$added}, skipped {$skipped}.\n";
if (!$dryRun && $added > 0) {
    echo "Next: Admin -> Cars -> edit each draft, add photos, check the price, then set Status to Available.\n";
}
