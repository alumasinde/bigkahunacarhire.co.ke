<?php
declare(strict_types=1);

/**
 * bin/seed.php — Idempotent seeder for the base defaults in
 * database/001_schema.sql.
 *
 * Re-applies roles, permissions, their mapping, car categories, settings
 * and the sample cars. Existing rows are never modified (the inserts end
 * in ON DUPLICATE KEY UPDATE id = id), so admin-edited settings, renamed
 * cars, bookings, users, customers and uploads are all left untouched.
 *
 * The default super_admin account is deliberately NOT seeded — its
 * password must not be written back onto a live site. Create or reset
 * admin accounts with database/set-admin-password.php.
 *
 * Safe to run any number of times:
 *   php bin/seed.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::connection();
// Native prepares leave the connection in unbuffered mode; this script
// interleaves lookups with writes, so force buffered queries.
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

$roles = [
    ['super_admin', 'Full system access'],
    ['manager', 'Manages fleet, bookings and content'],
    ['staff', 'Front-desk booking staff'],
];

$permissions = [
    ['cars.view', 'View fleet'],
    ['cars.manage', 'Create/edit/delete cars'],
    ['bookings.view', 'View bookings'],
    ['bookings.manage', 'Update booking status'],
    ['users.manage', 'Manage admin users'],
    ['settings.manage', 'Manage site/SEO settings'],
    ['messages.view', 'View contact messages'],
];

$rolePermissions = [
    'super_admin' => [
        'cars.view', 'cars.manage', 'bookings.view', 'bookings.manage',
        'users.manage', 'settings.manage', 'messages.view',
    ],
    'manager' => [
        'cars.view', 'cars.manage', 'bookings.view', 'bookings.manage',
        'messages.view',
    ],
    'staff' => ['cars.view', 'bookings.view', 'bookings.manage'],
];

$categories = [
    ['Economy', 'economy', 'Fuel-efficient cars for city driving'],
    ['SUV', 'suv', '4x4 and SUVs for family and off-road trips'],
    ['Luxury', 'luxury', 'Premium sedans for business and events'],
    ['Van & Minibus', 'van-minibus', 'Group and safari transport'],
];

$legalTerms = rtrim(<<<'TEXT'
By booking a vehicle with Big Kahuna Car Hire, you agree to the following terms:

1. ELIGIBILITY: The renter must be at least 23 years old, hold a valid national ID or passport, and hold a valid driving license (minimum 2 years driving experience) for the vehicle class booked.

2. DEPOSIT & PAYMENT: A non-refundable booking deposit is required to confirm a reservation. The balance is payable at pickup. Accepted payment methods include M-Pesa and cash.

3. VEHICLE CONDITION: The vehicle will be inspected jointly by the renter and Big Kahuna Car Hire staff before handover and upon return. Both parties will sign off on the vehicle's condition and fuel level at handover.

4. DAMAGE & LIABILITY: The renter is fully responsible for any damage, loss, or theft of the vehicle occurring during the rental period, including but not limited to collision damage, tyre damage, windscreen damage, interior damage, and loss of accessories. The renter agrees to cover the full cost of repair or replacement, and any applicable insurance excess, for damage not covered by insurance or arising from a breach of these terms (e.g. reckless driving, driving under the influence, use outside agreed geographic limits, or use by an unauthorized driver).

5. TRAFFIC OFFENSES: The renter is liable for all traffic fines, tolls, and penalties incurred during the rental period.

6. LATE RETURNS: Returning the vehicle later than the agreed return date/time without prior arrangement will incur additional daily charges at the standard rate.

7. FUEL POLICY: The vehicle is provided with a set fuel level and must be returned at the same level, or a refueling charge will apply.

8. CANCELLATIONS: Cancellations made less than 24 hours before pickup may forfeit the booking deposit.

9. GOVERNING LAW: These terms are governed by the laws of Kenya.

Please read these terms carefully. By ticking the box and proceeding, you confirm that you understand and accept full responsibility for the vehicle for the duration of your rental.
TEXT);

$settings = [
    ['general', 'site_name', 'Big Kahuna Car Hire'],
    ['general', 'tagline', 'Drive Kenya. Ride the Kahuna.'],
    ['general', 'phone_primary', '+254 792 717 461'],
    ['general', 'phone_secondary', ''],
    ['general', 'email', 'info@bigkahunacarhire.co.ke'],
    ['general', 'address', 'Nairobi, Kenya'],
    ['general', 'working_hours', 'Mon - Sun: 6:00 AM - 10:00 PM'],
    ['general', 'currency', 'KES'],
    ['general', 'facebook_url', 'https://facebook.com/bigkahunacarhire'],
    ['general', 'instagram_url', 'https://instagram.com/bigkahunacarhire'],
    ['general', 'twitter_url', 'https://x.com/bigkahunacarhire'],
    ['general', 'whatsapp_number', '254792717461'],
    ['general', 'linkedin_url', ''],
    ['general', 'youtube_url', ''],
    ['general', 'google_maps_embed', ''],

    ['seo', 'default_meta_title', 'Big Kahuna Car Hire | Self-Drive & Chauffeur Car Rental in Kenya'],
    ['seo', 'default_meta_description', 'Big Kahuna Car Hire offers affordable self-drive and chauffeur-driven car rentals across Kenya. Economy cars, SUVs, luxury sedans and vans — book online today.'],
    ['seo', 'default_meta_keywords', 'car hire kenya, car rental nairobi, self drive cars kenya, suv hire kenya, big kahuna car hire'],
    ['seo', 'og_image', '/assets/images/og-default.jpg'],
    ['seo', 'google_analytics_id', ''],
    ['seo', 'google_site_verification', ''],
    ['seo', 'robots', 'index, follow'],
    ['seo', 'home_title', 'Big Kahuna Car Hire | Self-Drive & Chauffeur Car Rental in Kenya'],
    ['seo', 'home_description', 'Book affordable, reliable self-drive and chauffeur car rentals in Kenya. Economy, SUV, luxury and van options with 24/7 support.'],
    ['seo', 'fleet_title', 'Our Fleet | Big Kahuna Car Hire'],
    ['seo', 'fleet_description', 'Browse our full fleet of economy cars, SUVs, luxury sedans and vans available for hire across Kenya.'],
    ['seo', 'about_title', 'About Us | Big Kahuna Car Hire'],
    ['seo', 'about_description', 'Learn about Big Kahuna Car Hire, a Kenyan-owned car rental company committed to safe, affordable and reliable transport.'],
    ['seo', 'contact_title', 'Contact Us | Big Kahuna Car Hire'],
    ['seo', 'contact_description', 'Get in touch with Big Kahuna Car Hire for bookings, quotes and support. Call, WhatsApp or visit us in Nairobi.'],
    ['seo', 'booking_title', 'Book a Car | Big Kahuna Car Hire'],
    ['seo', 'booking_description', 'Reserve your car online in minutes with Big Kahuna Car Hire. Fast confirmation, flexible pickup and drop-off.'],

    ['notifications', 'email_enabled', '1'],
    ['notifications', 'sms_enabled', '1'],
    ['notifications', 'admin_notification_email', 'admin@bigkahunacarhire.co.ke'],
    ['notifications', 'admin_notification_phone', '254792717461'],

    ['legal', 'terms_and_conditions', $legalTerms],
    ['legal', 'damage_disclaimer', 'I understand that I am fully responsible for any damage, loss, or theft of the vehicle during my rental period, and I agree to cover the full repair, replacement, or insurance excess cost for any such damage.'],

    ['paystack', 'enabled', '1'],
    ['paystack', 'deposit_percentage', '30'],
    ['paystack', 'display_label', 'Pay securely'],
    ['paystack', 'checkout_description', 'Pay your booking deposit securely using the payment methods available through Paystack.'],
    ['paystack', 'channels', 'card,mobile_money,bank_transfer'],

    ['mpesa', 'enabled', '0'],
    ['mpesa', 'stk_enabled', '0'],
    ['mpesa', 'manual_enabled', '0'],
];

$cars = [
    [
        'category' => 'SUV',
        'name' => 'Toyota Land Cruiser Prado',
        'slug' => 'toyota-land-cruiser-prado',
        'brand' => 'Toyota',
        'model' => 'Prado',
        'year' => null,
        'transmission' => 'automatic',
        'fuel_type' => 'diesel',
        'seats' => 7,
        'doors' => 5,
        'price_per_day' => '14000.00',
        'plate_number' => '',
        'location' => 'Nairobi',
        'description' => 'Rugged, comfortable 4x4 with seven seats and automatic transmission — ideal for safaris, upcountry roads and family trips across Kenya.',
        'image_path' => '/assets/images/cars/car_6a7dc5b65bd9f6.71559213.jpg',
        'status' => 'available',
        'featured' => 1,
        'meta_title' => 'Toyota Prado Hire Kenya | Big Kahuna Car Hire',
        'meta_description' => 'Hire a Toyota Land Cruiser Prado 4x4 in Kenya for safaris, upcountry travel and family trips. Seven seats, automatic transmission and diesel power.',
    ],
    [
        'category' => 'SUV',
        'name' => 'Toyota Harrier',
        'slug' => 'toyota-harrier',
        'brand' => 'Toyota',
        'model' => '60-Series Harrier',
        'year' => null,
        'transmission' => 'automatic',
        'fuel_type' => 'petrol',
        'seats' => 5,
        'doors' => 4,
        'price_per_day' => '11000.00',
        'plate_number' => '',
        'location' => 'Nairobi',
        'description' => 'Experience comfort and style with the Toyota Harrier. This premium 5-seater SUV offers a smooth automatic CVT transmission, spacious interior and refined driving experience, making it ideal for business travel, family trips, airport transfers and city excursions.',
        'image_path' => '/assets/images/cars/car_6a7dc731b38729.06466941.jpg',
        'status' => 'available',
        'featured' => 0,
        'meta_title' => 'Toyota Harrier Hire Kenya | Big Kahuna Car Hire',
        'meta_description' => 'Toyota Harrier car hire in Kenya with a luxury 5-seater SUV, automatic transmission, comfort and style for business and family travel.',
    ],
    [
        'category' => 'Van & Minibus',
        'name' => 'White Toyota Coaster',
        'slug' => 'white-toyota-coaster',
        'brand' => 'Toyota',
        'model' => 'Toyota',
        'year' => 2020,
        'transmission' => 'manual',
        'fuel_type' => 'diesel',
        'seats' => 25,
        'doors' => 3,
        'price_per_day' => '19000.00',
        'plate_number' => '',
        'location' => 'Nairobi',
        'description' => "The Toyota Coaster is a spacious and reliable 25-seater minibus, ideal for group tours, corporate travel, events, airport transfers and family trips. \r\n\r\nIt offers comfortable seating, ample passenger space and dependable performance for both city and long-distance travel.",
        'image_path' => '/assets/images/cars/car_6a7dca496a6c50.65309422.jpg',
        'status' => 'available',
        'featured' => 0,
        'meta_title' => 'White Toyota Coaster | Big Kahuna Car Hire',
        'meta_description' => 'Toyota Coaster car hire in Kenya with a spacious 25-seater diesel minibus, ideal for group travel, tours, events and corporate transport.',
    ],
    [
        'category' => 'SUV',
        'name' => 'Nissan X-Trail',
        'slug' => 'nissan-x-trail',
        'brand' => 'Nissan',
        'model' => 'X-Trail T32',
        'year' => null,
        'transmission' => 'automatic',
        'fuel_type' => 'petrol',
        'seats' => 5,
        'doors' => 5,
        'price_per_day' => '11000.00',
        'plate_number' => '',
        'location' => 'Nairobi',
        'description' => "The Nissan X-Trail is a comfortable and practical 5-seater SUV, ideal for family trips, business travel, airport transfers and city driving. \r\nIt offers a spacious interior, smooth automatic CVT transmission and a comfortable driving experience.",
        'image_path' => '/assets/images/cars/car_6a7dc9534d8b20.11147918.jpg',
        'status' => 'available',
        'featured' => 1,
        'meta_title' => 'Nissan X-Trail Hire Nairobi | Big Kahuna Car Hire',
        'meta_description' => 'Hire a Nissan X-Trail SUV in Nairobi for city runs and upcountry trips. Five seats, automatic transmission and a spacious, comfortable cabin.',
    ],
    [
        'category' => 'Luxury',
        'name' => 'Toyota Land Cruiser V8 (LC200)',
        'slug' => 'toyota-land-cruiser-v8-lc200',
        'brand' => 'Toyota',
        'model' => 'Toyota Land Cruiser V8',
        'year' => null,
        'transmission' => 'automatic',
        'fuel_type' => 'diesel',
        'seats' => 8,
        'doors' => 5,
        'price_per_day' => '25000.00',
        'plate_number' => '',
        'location' => 'Nairobi',
        'description' => "The Toyota Land Cruiser V8 is a powerful and luxurious 8-seater SUV built for comfort and demanding road conditions. \r\n\r\nWith its 4.5L V8 turbo-diesel engine, automatic transmission and 4WD capability, it is ideal for safaris, long-distance journeys, corporate travel and family trips.",
        'image_path' => '/assets/images/cars/car_6a7dcbcc225145.86881118.jpg',
        'status' => 'available',
        'featured' => 0,
        'meta_title' => 'Toyota Land Cruiser V8 | Big Kahuna Car Hire',
        'meta_description' => 'Toyota Land Cruiser V8 car hire in Kenya with an 8-seater luxury 4WD SUV, powerful diesel engine and automatic transmission for comfortable travel.',
    ],
];

$stats = [
    'roles' => ['inserted' => 0, 'existing' => 0],
    'permissions' => ['inserted' => 0, 'existing' => 0],
    'role_permissions' => ['inserted' => 0, 'existing' => 0],
    'car_categories' => ['inserted' => 0, 'existing' => 0],
    'settings' => ['inserted' => 0, 'existing' => 0],
    'cars' => ['inserted' => 0, 'existing' => 0],
];

$tally = static function (array &$stats, string $table, int $affected): void {
    // MySQL reports 1 for a fresh insert and 0 when the duplicate-key
    // clause turned the statement into a no-op.
    $stats[$table][$affected === 1 ? 'inserted' : 'existing']++;
};

try {
    // --- roles ------------------------------------------------------
    $insertRole = $pdo->prepare(
        'INSERT INTO roles (name, description) VALUES (:name, :description)
         ON DUPLICATE KEY UPDATE id = id'
    );
    foreach ($roles as [$name, $description]) {
        $insertRole->execute([':name' => $name, ':description' => $description]);
        $tally($stats, 'roles', $insertRole->rowCount());
    }

    // --- permissions ------------------------------------------------
    $insertPermission = $pdo->prepare(
        'INSERT INTO permissions (name, description) VALUES (:name, :description)
         ON DUPLICATE KEY UPDATE id = id'
    );
    foreach ($permissions as [$name, $description]) {
        $insertPermission->execute([':name' => $name, ':description' => $description]);
        $tally($stats, 'permissions', $insertPermission->rowCount());
    }

    // --- role_permissions -------------------------------------------
    $roleIds = [];
    foreach ($pdo->query('SELECT id, name FROM roles') as $row) {
        $roleIds[$row['name']] = (int) $row['id'];
    }
    $permissionIds = [];
    foreach ($pdo->query('SELECT id, name FROM permissions') as $row) {
        $permissionIds[$row['name']] = (int) $row['id'];
    }

    $insertRolePermission = $pdo->prepare(
        'INSERT INTO role_permissions (role_id, permission_id)
         VALUES (:role_id, :permission_id)
         ON DUPLICATE KEY UPDATE role_id = role_id'
    );
    foreach ($rolePermissions as $roleName => $permissionNames) {
        foreach ($permissionNames as $permissionName) {
            $insertRolePermission->execute([
                ':role_id' => $roleIds[$roleName],
                ':permission_id' => $permissionIds[$permissionName],
            ]);
            $tally($stats, 'role_permissions', $insertRolePermission->rowCount());
        }
    }

    // --- car categories ---------------------------------------------
    $insertCategory = $pdo->prepare(
        'INSERT INTO car_categories (name, slug, description)
         VALUES (:name, :slug, :description)
         ON DUPLICATE KEY UPDATE id = id'
    );
    foreach ($categories as [$name, $slug, $description]) {
        $insertCategory->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description,
        ]);
        $tally($stats, 'car_categories', $insertCategory->rowCount());
    }

    $categoryIdsByName = [];
    $categoryIdsBySlug = [];
    foreach ($pdo->query('SELECT id, name, slug FROM car_categories') as $row) {
        $categoryIdsByName[$row['name']] = (int) $row['id'];
        $categoryIdsBySlug[$row['slug']] = (int) $row['id'];
    }

    // --- sample cars ------------------------------------------------
    $insertCar = $pdo->prepare(
        'INSERT INTO cars
            (category_id, name, slug, brand, model, year, transmission,
             fuel_type, seats, doors, price_per_day, plate_number,
             location, description, image_path, status, featured,
             meta_title, meta_description)
         VALUES
            (:category_id, :name, :slug, :brand, :model, :year, :transmission,
             :fuel_type, :seats, :doors, :price_per_day, :plate_number,
             :location, :description, :image_path, :status, :featured,
             :meta_title, :meta_description)
         ON DUPLICATE KEY UPDATE id = id'
    );
    foreach ($cars as $car) {
        $categoryId = $categoryIdsByName[$car['category']]
            ?? $categoryIdsBySlug[$car['category']]
            ?? null;

        if ($categoryId === null) {
            throw new RuntimeException(
                "No car category matches '{$car['category']}' — sample cars cannot be linked"
            );
        }

        $insertCar->execute([
            ':category_id' => $categoryId,
            ':name' => $car['name'],
            ':slug' => $car['slug'],
            ':brand' => $car['brand'],
            ':model' => $car['model'],
            ':year' => $car['year'],
            ':transmission' => $car['transmission'],
            ':fuel_type' => $car['fuel_type'],
            ':seats' => $car['seats'],
            ':doors' => $car['doors'],
            ':price_per_day' => $car['price_per_day'],
            ':plate_number' => $car['plate_number'],
            ':location' => $car['location'],
            ':description' => $car['description'],
            ':image_path' => $car['image_path'],
            ':status' => $car['status'],
            ':featured' => $car['featured'],
            ':meta_title' => $car['meta_title'],
            ':meta_description' => $car['meta_description'],
        ]);
        $tally($stats, 'cars', $insertCar->rowCount());
    }

    // --- settings ---------------------------------------------------
    $insertSetting = $pdo->prepare(
        'INSERT INTO settings (setting_group, setting_key, setting_value)
         VALUES (:setting_group, :setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE id = id'
    );
    foreach ($settings as [$group, $key, $value]) {
        $insertSetting->execute([
            ':setting_group' => $group,
            ':setting_key' => $key,
            ':setting_value' => $value,
        ]);
        $tally($stats, 'settings', $insertSetting->rowCount());
    }
} catch (Throwable $e) {
    fwrite(STDERR, "\nSeeding failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Rows seeded before the failure stay in place; fix the cause\n");
    fwrite(STDERR, "and run `php bin/seed.php` again — existing rows are skipped.\n");
    exit(1);
}

echo "Big Kahuna Car Hire — seeding base defaults\n";
echo str_repeat('-', 52) . "\n";
foreach ($stats as $table => $counts) {
    printf(
        "  %-18s %2d inserted, %2d already present\n",
        $table,
        $counts['inserted'],
        $counts['existing']
    );
}
echo str_repeat('-', 52) . "\n";
echo "Existing rows were left untouched — admin edits are preserved.\n";
echo "Admin users are never seeded; use database/set-admin-password.php.\n";
