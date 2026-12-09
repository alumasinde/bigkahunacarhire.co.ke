<?php
declare(strict_types=1);

final class FleetController
{
    public function index(): void
    {
        $carService = CarService::make();
        $filters = [
            'category' => is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '',
            'transmission' => is_string($_GET['transmission'] ?? null) ? trim($_GET['transmission']) : '',
            'seats' => is_string($_GET['seats'] ?? null) ? trim($_GET['seats']) : '',
            'max_price' => is_string($_GET['max_price'] ?? null) ? trim($_GET['max_price']) : '',
        ];
        $hasFilters = implode('', $filters) !== '' || !empty(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY));

        $fleetCars = $carService->search($filters);
        $fleetPhoto = null;
        foreach ($fleetCars as $fleetCar) {
            if (!empty($fleetCar['image_path'])) { $fleetPhoto = $fleetCar['image_path']; break; }
        }

        view('fleet', [
            'seo' => [
                'title' => $hasFilters ? 'Available Cars | Big Kahuna Car Hire Kenya' : (seo_for('fleet')['title'] ?? 'Car Hire Fleet in Kenya | Big Kahuna'),
                'description' => $hasFilters ? 'Browse filtered Big Kahuna car hire options in Kenya. Compare vehicle specifications and advertised daily rates.' : (seo_for('fleet')['description'] ?? 'Browse the Big Kahuna car hire fleet in Kenya.'),
                'keywords' => '',
                'og_image' => $fleetPhoto ?: setting('seo', 'og_image'),
                'robots' => $hasFilters ? 'noindex, follow' : 'index, follow',
                'schema_type' => 'CollectionPage',
            ],
            'cars' => $fleetCars,
            'categories' => $carService->allCategories(),
            'filters' => $filters,
            'hasFilters' => $hasFilters,
        ]);
    }

    /** Booked dates for the calendar on a car page (JSON, dates only). */
    public function availability(string $slug): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=120');
        $car = CarService::make()->findBySlug($slug);
        if (!$car || in_array($car['status'], ['draft', 'retired'], true) || setting('booking', 'car_calendar_enabled', '0') !== '1') {
            http_response_code(404);
            echo json_encode(['ok' => false]);
            return;
        }
        $month = (string) ($_GET['month'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
        $start = new DateTimeImmutable($month . '-01');
        $min = new DateTimeImmutable(date('Y-m-01'));
        $max = $min->modify('+12 months');
        if ($start < $min) $start = $min;
        if ($start > $max) $start = $max;
        $end = $start->modify('+2 months -1 day');

        echo json_encode([
            'ok' => true,
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'inMaintenance' => $car['status'] === 'maintenance',
            'days' => BookingService::make()->bookedDays((int) $car['id'], $start->format('Y-m-d'), $end->format('Y-m-d')),
        ]);
    }

    public function show(string $slug): void
    {
        $carService = CarService::make();
        $car = $carService->findBySlug($slug);

        // Draft cars are unpublished: visitors get "not found", while signed-in
        // staff who can view cars see a preview with a draft notice.
        $isDraftPreview = $car && $car['status'] === 'draft' && Auth::check() && Auth::can('cars.view');
        if ($car && $car['status'] === 'draft' && !$isDraftPreview) {
            $car = null;
        }

        if (!$car) {
            http_response_code(404);
            view('404', ['seo' => ['title' => 'Car Not Found | Big Kahuna Car Hire', 'description' => 'The requested vehicle could not be found.', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow']]);
            return;
        }

        $location = trim((string)($car['location'] ?? 'Kenya'));
        $name = trim((string)$car['name']);
        $category = trim((string)($car['category_name'] ?? ''));
        $defaultTitle = $name . ' Hire in ' . ($location ?: 'Kenya') . ' | Big Kahuna Car Hire';
        $defaultDescription = sprintf(
            '%s %s hire in %s. %d seats, %s transmission. %s. View specifications and book with Big Kahuna Car Hire.',
            $name,
            $category,
            $location ?: 'Kenya',
            (int)$car['seats'],
            ucfirst((string)$car['transmission']),
            car_is_quote($car) ? 'Price on request' : 'From ' . money($car['price_per_day']) . ' per day'
        );

        view('car-detail', [
            'seo' => [
                'title' => $car['meta_title'] ?: $defaultTitle,
                'description' => $car['meta_description'] ?: $defaultDescription,
                'keywords' => '',
                'og_image' => $car['image_path'] ?: setting('seo', 'og_image'),
                'robots' => in_array($car['status'], ['retired', 'draft'], true) ? 'noindex, nofollow' : 'index, follow',
                'schema_type' => 'Product',
            ],
            'car' => $car,
            'isDraftPreview' => $isDraftPreview,
            'gallery' => $carService->gallery((int)$car['id']),
        ]);
    }
}
