<?php
declare(strict_types=1);

/**
 * bin/import-starter-content.php — One-time import of starter SEO content.
 *
 * Adds new location / airport pages and starter travel guides. Everything is
 * created HIDDEN (location pages inactive, guides as drafts) so you can read,
 * adjust and publish each one from the admin:
 *   - Admin -> SEO Pages: edit, tick "Active" to publish.
 *   - Admin -> Guides: edit, preview, set Status to Published.
 *
 * Safe to run more than once: a page or guide whose address already exists is
 * skipped and never changed. Needs migration 032 (guides table).
 *
 *   php bin/import-starter-content.php --dry-run
 *   php bin/import-starter-content.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/config.php';

$dryRun = in_array('--dry-run', $argv, true);
$db = Database::connection();
if (!(int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guides'")->fetchColumn()) {
    fwrite(STDERR, "The guides table is missing. Run `php bin/migrate.php` first (migration 032).\n");
    exit(1);
}

$site = setting('general', 'site_name', 'Big Kahuna Car Hire');

// ---------------------------------------------------------------------------
// Location and airport pages (created inactive)
// ---------------------------------------------------------------------------
$pages = [
    [
        'page_key' => 'locations/westlands', 'page_type' => 'location', 'name' => 'Westlands', 'slug' => 'westlands',
        'title' => 'Car Hire in Westlands, Nairobi | Self Drive & Chauffeur | Big Kahuna',
        'meta_description' => 'Car hire in Westlands, Nairobi for business trips, hotel stays and weekend getaways. Self-drive or with a chauffeur, with pickup arranged in Westlands.',
        'h1' => 'Car Hire in Westlands',
        'intro' => 'Staying or working in Westlands? Hire a clean, reliable car for meetings around Nairobi, airport runs or a weekend out of town, self-drive or with one of our chauffeurs.',
        'areas' => ['Westlands', 'Parklands', 'Spring Valley', 'Riverside', 'Lavington', 'Kileleshwa'],
        'sections' => [
            ['Cars for business and hotel stays in Westlands', "Westlands is home to many of Nairobi's offices, hotels and restaurants, and a car makes it easier to move between meetings without waiting for rides. Choose a comfortable sedan for city driving, an SUV for longer trips, or a chauffeur if you would rather not deal with Nairobi traffic and parking."],
            ['Pickup and drop-off in Westlands', 'Tell us your hotel, office or apartment when you book and we will confirm a convenient handover point and time. Many guests combine a Westlands pickup with a JKIA return, which is easy to arrange.'],
        ],
        'faqs' => [
            ['Can you deliver the car to my hotel in Westlands?', 'Yes, handover at hotels, offices and apartments in Westlands can be arranged. Add the address when you book and we will confirm the details.'],
            ['Is a chauffeur available for business meetings?', 'Yes. Choose "With chauffeur" on the booking form and a professional driver will handle the traffic and parking while you focus on your day.'],
            ['Can I pick up in Westlands and return at the airport?', 'Yes, choose a different return location on the booking form and we will confirm it with you.'],
        ],
        'related' => [['JKIA Airport Car Hire', 'airports/jkia'], ['Chauffeur Car Hire', 'services/chauffeur'], ['Car Hire in Nairobi', 'locations/nairobi']],
    ],
    [
        'page_key' => 'locations/karen', 'page_type' => 'location', 'name' => 'Karen', 'slug' => 'karen',
        'title' => 'Car Hire in Karen, Nairobi | SUVs & Family Cars | Big Kahuna',
        'meta_description' => 'Car hire in Karen and Langata for family trips, safaris and day outings. SUVs, family cars and chauffeur options with pickup in Karen.',
        'h1' => 'Car Hire in Karen',
        'intro' => 'From Karen it is a short drive to Nairobi National Park and an easy start for trips south and west of the city. Hire a family car or SUV with pickup arranged in Karen or Langata.',
        'areas' => ['Karen', 'Langata', 'Hardy', 'Bomas', 'Ngong Road', 'Galleria'],
        'sections' => [
            ['Family trips and day outings from Karen', 'Karen is a popular base for families and visitors, close to Nairobi National Park, the Giraffe Centre and the Ngong Hills. A spacious SUV or 7-seater makes these outings and longer drives to Magadi, Naivasha or the Maasai Mara comfortable.'],
            ['Pickup in Karen and Langata', 'Share your home, hotel or guest house address when you book. We will confirm the handover time and location, and can arrange the return at JKIA or Wilson Airport if your trip ends there.'],
        ],
        'faqs' => [
            ['Which car is best for Nairobi National Park?', 'A higher-clearance SUV gives a better view and copes more easily with the park roads, especially after rain. Ask us and we will suggest a suitable car from the fleet.'],
            ['Do you have 7-seater cars for families?', 'Yes, we have 7 and 8-seater vehicles. Filter the fleet by seats or ask us for the best option for your group.'],
            ['Can I return the car at Wilson Airport?', 'Yes, a Wilson Airport return can be arranged. Choose it as your return location when booking.'],
        ],
        'related' => [['Wilson Airport Car Hire', 'airports/wilson'], ['SUV Car Hire', 'services/suv-hire'], ['Car Hire in Nairobi', 'locations/nairobi']],
    ],
    [
        'page_key' => 'locations/naivasha', 'page_type' => 'location', 'name' => 'Naivasha', 'slug' => 'naivasha',
        'title' => 'Car Hire for Naivasha Trips | Self Drive from Nairobi | Big Kahuna',
        'meta_description' => 'Hire a car in Nairobi for Lake Naivasha, Hell\'s Gate and Crescent Island. Self-drive SUVs and family cars, or travel with a chauffeur.',
        'h1' => 'Car Hire for Naivasha',
        'intro' => 'Lake Naivasha is one of the most popular getaways from Nairobi, about two hours away. Collect your car in Nairobi and explore the lake, Hell\'s Gate and the surrounding Rift Valley at your own pace.',
        'areas' => ['Lake Naivasha', "Hell's Gate", 'Crescent Island', 'Moi South Lake Road', 'Longonot', 'Kongoni'],
        'sections' => [
            ['Driving from Nairobi to Naivasha', 'Most visitors drive from Nairobi via the Nairobi–Nakuru highway, with views over the Rift Valley along the way. Allow extra time on Friday and Sunday afternoons, when weekend traffic is heavy.'],
            ['Choosing a car for Naivasha', 'A saloon car is fine on the main roads around the lake. For Hell\'s Gate, lodge access roads or the rainy season, an SUV with good ground clearance is more comfortable. Families and groups can choose our 7 and 8-seaters.'],
        ],
        'faqs' => [
            ['How long is the drive from Nairobi to Naivasha?', 'Usually around two hours, depending on traffic leaving Nairobi and where around the lake you are staying.'],
            ['Can I drive inside Hell\'s Gate National Park?', 'Yes, visitors can drive in Hell\'s Gate. Check park entry requirements and fees before you go; an SUV is recommended after rain.'],
            ['Do you deliver cars to Naivasha?', 'Cars are normally collected in Nairobi. Contact us if you need delivery or collection in Naivasha and we will confirm what is possible.'],
        ],
        'related' => [['SUV Car Hire', 'services/suv-hire'], ['Self Drive Car Hire', 'services/self-drive'], ['4x4 Car Hire', 'services/4x4-hire']],
    ],
    [
        'page_key' => 'locations/nakuru', 'page_type' => 'location', 'name' => 'Nakuru', 'slug' => 'nakuru',
        'title' => 'Car Hire for Nakuru Trips | Self Drive & Chauffeur | Big Kahuna',
        'meta_description' => 'Hire a car in Nairobi for Nakuru, Lake Nakuru National Park and the Rift Valley. SUVs for park drives, family cars and chauffeur options.',
        'h1' => 'Car Hire for Nakuru',
        'intro' => 'Heading to Nakuru for business, a family visit or Lake Nakuru National Park? Hire a car in Nairobi and drive the scenic Rift Valley route at your own pace.',
        'areas' => ['Nakuru Town', 'Lake Nakuru National Park', 'Milimani', 'Lanet', 'Menengai Crater', 'Gilgil'],
        'sections' => [
            ['Lake Nakuru National Park by car', 'Lake Nakuru National Park is known for rhinos, flamingos and tree-climbing lions. An SUV with good clearance is the most comfortable choice for the park roads and gives everyone a better view.'],
            ['Business and family trips to Nakuru', 'Nakuru is around three hours from Nairobi on the main highway. A comfortable saloon or a chauffeur-driven car is ideal for business trips, while 7-seaters suit families and groups.'],
        ],
        'faqs' => [
            ['Which car should I hire for Lake Nakuru National Park?', 'An SUV is recommended for the park roads, especially in the rainy season. Ask us and we will match a car to your plans.'],
            ['Can I combine Nakuru and Naivasha in one trip?', 'Yes, many visitors combine both. Our weekly rate makes longer Rift Valley road trips better value.'],
            ['Is a driver available for the trip?', 'Yes, choose "With chauffeur" when booking for a professional driver who knows the route.'],
        ],
        'related' => [['Car Hire for Naivasha', 'locations/naivasha'], ['SUV Car Hire', 'services/suv-hire'], ['Chauffeur Car Hire', 'services/chauffeur']],
    ],
    [
        'page_key' => 'locations/maasai-mara', 'page_type' => 'location', 'name' => 'Maasai Mara', 'slug' => 'maasai-mara',
        'title' => 'Self Drive Safari to the Maasai Mara | 4x4 Car Hire | Big Kahuna',
        'meta_description' => 'Hire a 4x4 or SUV in Nairobi for a self-drive safari to the Maasai Mara, or travel with an experienced driver. Tips, routes and the right vehicle.',
        'h1' => 'Car Hire for a Maasai Mara Safari',
        'intro' => 'Drive yourself to the Maasai Mara, or let one of our drivers take you. Collect a well-prepared 4x4 or SUV in Nairobi and enjoy the freedom of a safari on your own schedule.',
        'areas' => ['Sekenani Gate', 'Talek', 'Narok', 'Mara Triangle', 'Ololaimutiek', 'Musiara'],
        'sections' => [
            ['The right vehicle for the Mara', 'Roads inside the reserve are unpaved and can be muddy after rain, so a 4x4 or high-clearance SUV is strongly recommended. Our team will help you choose a car with the space and clearance your group needs.'],
            ['Self-drive or with a driver', 'Self-drive gives you complete flexibility. If you would rather relax and watch for wildlife, choose "With chauffeur" for a driver who knows the route. Read our guide to driving from Nairobi to the Maasai Mara before you go.'],
        ],
        'faqs' => [
            ['How long is the drive from Nairobi to the Maasai Mara?', 'Plan for about five to six hours to the main gates, depending on the gate, road conditions and stops. Leave Nairobi early to arrive in daylight.'],
            ['Do I need a 4x4 for the Maasai Mara?', 'A 4x4 or high-clearance SUV is strongly recommended, especially in the rainy seasons. A saloon car is not suitable for driving inside the reserve.'],
            ['Can I hire a car with a driver for the safari?', 'Yes. Choose "With chauffeur" when booking, or contact us for a quote for a longer safari itinerary.'],
        ],
        'related' => [['4x4 Car Hire', 'services/4x4-hire'], ['Chauffeur Car Hire', 'services/chauffeur'], ['Monthly Car Hire', 'services/monthly-car-hire']],
    ],
    [
        'page_key' => 'locations/diani', 'page_type' => 'location', 'name' => 'Diani', 'slug' => 'diani',
        'title' => 'Car Hire for Diani Beach | South Coast Car Rental | Big Kahuna',
        'meta_description' => 'Car hire for Diani Beach and Kenya\'s South Coast. Self-drive and chauffeur options for beach holidays, with pickup arranged on the Coast.',
        'h1' => 'Car Hire for Diani Beach',
        'intro' => 'Explore Diani and the South Coast at your own pace, from the beach to Shimba Hills and Kisite-Mpunguti. Hire a car for your coast holiday, self-drive or with a driver.',
        'areas' => ['Diani Beach', 'Ukunda', 'Galu', 'Tiwi', 'Shimba Hills', 'Msambweni'],
        'sections' => [
            ['Getting around the South Coast', 'Diani Beach Road runs the length of the resort area, with restaurants, supermarkets and beaches all within a short drive. A car lets you explore further, to Shimba Hills National Reserve, Wasini Island boat trips and quieter beaches to the south.'],
            ['Arriving by air or from Mombasa', 'Travellers arrive through Moi International Airport in Mombasa or Ukunda Airstrip. From Mombasa, the route south crosses to the South Coast, so allow extra time at busy hours. Contact us to arrange pickup on the Coast.'],
        ],
        'faqs' => [
            ['Can I collect a car in Mombasa and drive to Diani?', 'Yes. Contact us with your arrival details and we will confirm pickup at Mombasa or on the South Coast.'],
            ['Which car is best for a Diani holiday?', 'A compact car is easy for beach-road trips, while families may prefer a 7-seater. For Shimba Hills, choose an SUV.'],
            ['Is a driver available on the Coast?', 'Yes, ask for a chauffeur-driven car when booking and we will confirm availability for your dates.'],
        ],
        'related' => [['Car Hire in Mombasa', 'locations/mombasa'], ['Mombasa Airport Car Hire', 'airports/mombasa'], ['Chauffeur Car Hire', 'services/chauffeur']],
    ],
    [
        'page_key' => 'airports/wilson', 'page_type' => 'airport', 'name' => 'Wilson Airport', 'slug' => 'wilson',
        'title' => 'Wilson Airport Car Hire, Nairobi | Pickup & Drop-off | Big Kahuna',
        'meta_description' => 'Car hire at Wilson Airport, Nairobi for safari flights and domestic travel. Arrange pickup or drop-off at Wilson with self-drive or chauffeur options.',
        'h1' => 'Wilson Airport Car Hire',
        'intro' => 'Flying in from a safari or a domestic flight? Have your car ready at Wilson Airport, or drop it off there before you fly out to the Mara, the Coast or Lamu.',
        'areas' => ['Wilson Airport', 'Langata Road', 'Karen', 'South C', 'Nairobi West', 'CBD'],
        'sections' => [
            ['Pickup and drop-off at Wilson', "Wilson Airport is Nairobi's main hub for domestic and safari flights. Share your flight details when you book and we will confirm the handover. Returning a car at Wilson before a flight is a simple way to end a Nairobi stay."],
            ['Combining Wilson and JKIA', 'Many travellers land at JKIA, spend time in Nairobi, then fly on from Wilson. You can pick up at one airport and return at the other; choose both locations on the booking form.'],
        ],
        'faqs' => [
            ['Can I return my car at Wilson Airport before a safari flight?', 'Yes. Choose Wilson Airport as your return location and share your flight time so we can plan the handover.'],
            ['Do you track flight delays?', 'Share your flight number when booking and keep your phone on; we will coordinate the handover if your flight time changes.'],
            ['Is Wilson Airport far from JKIA?', 'They are on different sides of the city, so allow plenty of time in Nairobi traffic if you are connecting between the two.'],
        ],
        'related' => [['JKIA Airport Car Hire', 'airports/jkia'], ['Car Hire in Karen', 'locations/karen'], ['Airport Car Hire', 'services/airport-car-hire']],
    ],
];

// ---------------------------------------------------------------------------
// Starter travel guides (created as drafts)
// ---------------------------------------------------------------------------
$guides = [
    [
        'title' => 'Nairobi to the Maasai Mara by car: a self-drive guide',
        'excerpt' => 'Route, driving time, the right vehicle and practical tips for driving yourself from Nairobi to the Maasai Mara National Reserve.',
        'meta_title' => 'Nairobi to Maasai Mara by Car: Self-Drive Guide',
        'meta_description' => 'How to drive from Nairobi to the Maasai Mara: route, driving time, which car to hire, fuel and safety tips for a self-drive safari.',
        'car_names' => ['Toyota Land Cruiser Prado', 'Toyota Vanguard', 'Toyota Harrier'],
        'body' => <<<'MD'
Driving yourself to the Maasai Mara is one of the best road trips in Kenya. You set your own schedule, stop where you like and spend as long as you want with the wildlife. Here is what to know before you go.

## The route

Most self-drivers leave Nairobi on the road towards Naivasha, drop down the Rift Valley escarpment at Mai Mahiu, then continue to Narok, the last big town before the reserve. From Narok, the road continues towards the main gates such as Sekenani and Talek.

> Leave Nairobi early, ideally before 7 am. You avoid city traffic, enjoy the Rift Valley views in the morning light and arrive at the reserve with plenty of daylight left.

## How long does it take?

Plan for about five to six hours from Nairobi to the main gates, including a short break. Road works, weather and the gate you are heading to all change the time, so build in extra time rather than racing to beat the light.

## Which car should you hire?

Roads inside the reserve are unpaved and can turn to deep mud after rain. A **4x4 or high-clearance SUV** is strongly recommended. A saloon car is not suitable for driving inside the Mara.

- For couples and small groups: a mid-size SUV gives clearance and comfort.
- For families: choose a 7-seater SUV with room for luggage.
- Prefer not to drive? Choose a car **with a chauffeur** and enjoy the view.

Browse the [fleet](/fleet) or [ask our team](/contact) which car suits your trip.

## Fuel, cash and connectivity

1. Fill up in Narok. Fuel inside and around the reserve is limited and more expensive.
2. Carry some cash for small purchases, but expect most park fees to be paid by card or mobile money; check the current fees and payment options before you travel.
3. Mobile signal is patchy in parts of the reserve, so download offline maps before you leave Nairobi.

## Driving in the reserve

- Stay on established tracks and follow the reserve's rules and opening hours.
- Keep a respectful distance from animals and never get out of the car except at designated places.
- Drive slowly: wildlife, ruts and other vehicles appear quickly.

## Ready to plan your safari?

Hiring for a week or more? Our [weekly rate](/book) brings the daily price down automatically. [Book online](/book) or message us on WhatsApp and we will help you choose the right vehicle.
MD,
    ],
    [
        'title' => 'Self-drive car hire in Kenya: requirements and tips for visitors',
        'excerpt' => 'What you need to hire and drive a car in Kenya: licences, documents, deposits, road rules and practical tips for a smooth trip.',
        'meta_title' => 'Self-Drive Car Hire in Kenya: Requirements & Tips',
        'meta_description' => 'Driving licence, ID, deposit and road rules for self-drive car hire in Kenya, plus practical tips for visitors driving in Nairobi and beyond.',
        'car_names' => ['Toyota Axio', 'Toyota Harrier', 'Toyota Allion'],
        'body' => <<<'MD'
Self-drive car hire is the most flexible way to see Kenya. Here is what you need, and a few tips to make the trip easy.

## What you need to hire a car

- A **valid driving licence**. Visitors can usually drive on a valid foreign licence for a limited period; an International Driving Permit alongside it is recommended. Kenyan residents need a valid Kenyan licence.
- Your **national ID or passport**.
- A **phone number** we can reach you on during the rental.
- A **deposit** to secure the booking. You can pay securely online by M-Pesa or card.

See our [full rental requirements](/requirements) for details. You can also upload your ID and licence when you book, which makes handover much quicker.

## Driving in Kenya: the basics

- Kenya drives on the **left**.
- Always wear your seatbelt and keep to the speed limits; police checks are common.
- Avoid driving between towns at night where you can. Unlit roads, pedestrians and livestock make night driving harder.
- In Nairobi, allow plenty of time at rush hour, and use a navigation app for live traffic.

## Choosing the right car

1. **City and business trips:** a compact or saloon car is economical and easy to park.
2. **Upcountry and national parks:** an SUV with good ground clearance copes better with rough or wet roads.
3. **Families and groups:** a 7 or 8-seater fits everyone plus luggage.

Not sure? [Browse the fleet](/fleet) or ask us on WhatsApp.

> Hiring for 7 days or more? Weekly and monthly rates are applied automatically when you book, so longer trips cost less per day.

## Before you drive away

- Walk around the car with our team and note any existing marks on the handover form.
- Check the fuel level and the spare tyre.
- Save our phone number, so help is one call away.

Ready to go? [Book your car online](/book) in a few minutes.
MD,
    ],
    [
        'title' => 'Which car should you hire for a Kenyan safari?',
        'excerpt' => 'SUV, 4x4, 7-seater or a car with a driver? How to choose the right vehicle for a self-drive safari in Kenya.',
        'meta_title' => 'Best Car to Hire for a Kenyan Safari',
        'meta_description' => 'How to choose a safari car in Kenya: 4x4 vs SUV, seats and luggage, self-drive vs chauffeur, and which parks need what.',
        'car_names' => ['Toyota Land Cruiser Prado', 'Toyota Vanguard', 'Toyota Alphard'],
        'body' => <<<'MD'
The right car makes a safari comfortable and safe. The wrong one can mean a stressful drive or a missed sighting. Here is how to choose.

## 4x4 or SUV?

For the **Maasai Mara, Amboseli and similar parks**, a 4x4 or a high-clearance SUV is the safe choice. Park roads are unpaved and become slippery after rain. For **Lake Nakuru, Naivasha or Nairobi National Park** in the dry season, a high-clearance SUV is usually enough.

> When in doubt, choose more ground clearance. It matters more than engine size on rough tracks.

## How many seats do you need?

- Two to three travellers: a mid-size SUV gives everyone a window and leaves room for bags.
- Four to six travellers: a 7-seater SUV keeps the group together.
- Larger groups: consider a van with a driver, or two vehicles.

Remember luggage. Soft bags pack far better than hard suitcases.

## Self-drive or with a driver?

Self-drive gives total freedom and is great value. A **chauffeur** means you can watch for wildlife instead of the road, and the driver knows the routes. On the booking form you can choose either option for any car.

## Our safari favourites

Have a look at the vehicles recommended on this page, or browse the whole [fleet](/fleet). If you are planning a longer itinerary, [ask us for a quote](/contact) and we will suggest the best setup.

## Final checklist

1. Confirm the park roads and season with your lodge or camp.
2. Book early for July to October, the busiest safari months.
3. Hiring for a week or more? The weekly rate is applied automatically when you [book online](/book).
MD,
    ],
    [
        'title' => 'Arriving at JKIA: how to pick up your hire car and get going',
        'excerpt' => 'Landing at Jomo Kenyatta International Airport? How airport car hire pickup works, what to have ready and tips for driving out of JKIA.',
        'meta_title' => 'JKIA Car Hire Pickup: Arrival Guide',
        'meta_description' => 'How to pick up a hire car at JKIA, Nairobi: what to share when booking, documents to have ready, and tips for driving from the airport.',
        'car_names' => ['Toyota Harrier', 'Toyota Axio', 'Toyota Voxy'],
        'body' => <<<'MD'
Picking up your car at Jomo Kenyatta International Airport (JKIA) means you can drive straight to your hotel or start your road trip the moment you land.

## When you book

- Choose **JKIA** as your pickup location.
- Add your **flight number and arrival time** in the notes, so we can plan the handover around your arrival.
- Upload your ID and driving licence when you book to make the handover quicker.

[Book your airport pickup](/book) or read more about [JKIA car hire](/airports/jkia).

## When you land

1. Clear immigration and collect your bags.
2. Turn your phone on. Our team will contact you to meet at the agreed point.
3. Walk around the car together, check the fuel and sign the handover form.

> Arriving late at night? Let us know in advance. If you would rather not drive after a long flight, choose a car **with a chauffeur** for the first day.

## Driving out of JKIA

- Traffic between the airport and the city can be heavy at peak times, so use a navigation app for live traffic.
- The Nairobi Expressway is a quicker toll route towards the city and Westlands; check the current toll payment options before you use it.
- Kenya drives on the left. Take a few minutes in the car park to get comfortable before joining the main road.

## Returning the car

Choose JKIA as your return location, and allow plenty of time for traffic and check-in. Tell us your departure flight time and we will plan the drop-off with you.
MD,
    ],
];

// ---------------------------------------------------------------------------

$existsPage = $db->prepare('SELECT id FROM seo_pages WHERE page_key = :k');
$existsGuide = $db->prepare('SELECT id FROM guides WHERE slug = :s');
$carId = $db->prepare("SELECT id FROM cars WHERE name = :n AND status NOT IN ('retired') LIMIT 1");
$added = 0;
$skipped = 0;

echo ($dryRun ? "DRY RUN — nothing will be saved.\n" : '') . "Location and airport pages (created inactive):\n";
foreach ($pages as $i => $p) {
    $existsPage->execute([':k' => $p['page_key']]);
    if ($existsPage->fetchColumn()) {
        echo "  skip   /{$p['page_key']} (already exists)\n";
        $skipped++;
        continue;
    }
    if ($dryRun) {
        echo "  would add /{$p['page_key']}\n";
        $added++;
        continue;
    }
    $db->beginTransaction();
    try {
        $db->prepare(
            'INSERT INTO seo_pages (page_key, page_type, name, slug, title, meta_description, h1, intro, areas_json, is_active, is_indexable, sort_order)
             VALUES (:k, :t, :n, :s, :title, :md, :h1, :intro, :areas, 0, 1, :sort)'
        )->execute([
            ':k' => $p['page_key'], ':t' => $p['page_type'], ':n' => $p['name'], ':s' => $p['slug'],
            ':title' => $p['title'], ':md' => $p['meta_description'], ':h1' => $p['h1'], ':intro' => $p['intro'],
            ':areas' => json_encode($p['areas'], JSON_UNESCAPED_UNICODE), ':sort' => 100 + $i * 10,
        ]);
        $pageId = (int) $db->lastInsertId();
        foreach ($p['sections'] as $n => [$heading, $body]) {
            $db->prepare('INSERT INTO seo_page_content (page_id, heading, body, sort_order, is_active) VALUES (:p, :h, :b, :o, 1)')
                ->execute([':p' => $pageId, ':h' => $heading, ':b' => $body, ':o' => ($n + 1) * 10]);
        }
        foreach ($p['faqs'] as $n => [$q, $a]) {
            $db->prepare('INSERT INTO seo_page_faqs (page_id, question, answer, sort_order, is_active) VALUES (:p, :q, :a, :o, 1)')
                ->execute([':p' => $pageId, ':q' => $q, ':a' => $a, ':o' => ($n + 1) * 10]);
        }
        foreach ($p['related'] as $n => [$label, $target]) {
            $db->prepare('INSERT INTO seo_page_related (page_id, label, target_key, sort_order) VALUES (:p, :l, :t, :o)')
                ->execute([':p' => $pageId, ':l' => $label, ':t' => $target, ':o' => ($n + 1) * 10]);
        }
        $db->commit();
        echo "  added  /{$p['page_key']} (inactive)\n";
        $added++;
    } catch (Throwable $e) {
        $db->rollBack();
        echo "  FAILED /{$p['page_key']}: {$e->getMessage()}\n";
    }
}

echo "\nTravel guides (created as drafts):\n";
foreach ($guides as $g) {
    $slug = slugify($g['title']);
    $existsGuide->execute([':s' => $slug]);
    if ($existsGuide->fetchColumn()) {
        echo "  skip   /guides/{$slug} (already exists)\n";
        $skipped++;
        continue;
    }
    $ids = [];
    foreach ($g['car_names'] as $name) {
        $carId->execute([':n' => $name]);
        if ($id = $carId->fetchColumn()) $ids[] = (int) $id;
    }
    if ($dryRun) {
        echo "  would add /guides/{$slug}\n";
        $added++;
        continue;
    }
    $db->prepare(
        "INSERT INTO guides (title, slug, excerpt, body, meta_title, meta_description, related_car_ids, status)
         VALUES (:t, :s, :e, :b, :mt, :md, :cars, 'draft')"
    )->execute([
        ':t' => $g['title'], ':s' => $slug, ':e' => $g['excerpt'], ':b' => $g['body'],
        ':mt' => $g['meta_title'], ':md' => $g['meta_description'], ':cars' => $ids ? implode(',', $ids) : null,
    ]);
    echo "  added  /guides/{$slug} (draft)\n";
    $added++;
}

echo "\n" . ($dryRun ? 'Would add' : 'Added') . " {$added}, skipped {$skipped}.\n";
if (!$dryRun && $added > 0) {
    echo "Next: review each page in Admin -> SEO Pages (tick Active to publish) and each guide in Admin -> Guides (Preview, then Publish).\n";
}
