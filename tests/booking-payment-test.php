<?php
declare(strict_types=1);

/**
 * Booking + payment regression suite.
 *
 * Runs against the configured local database and a throwaway PHP server.
 * All rows it creates use a TSTQA prefix or a tstqa. email and are removed
 * in the finally block, so it is safe to re-run.
 *
 *   php tests/booking-payment-test.php
 */

require dirname(__DIR__) . '/config/config.php';

spl_autoload_register(static function (string $class): void {
    foreach ([APP_ROOT . '/app/Controllers/', APP_ROOT . '/app/Services/'] as $dir) {
        $file = $dir . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

$passes = [];
$failures = [];

function pass(string $message): void { global $passes; $passes[] = $message; }
function fail(string $message): void { global $failures; $failures[] = $message; }
function check(bool $condition, string $message): void { $condition ? pass($message) : fail($message); }

/**
 * @param callable():mixed $fn
 */
function expect_throws(callable $fn, string $needle, string $label): void
{
    try {
        $fn();
        fail($label . ' (no exception thrown)');
    } catch (Throwable $e) {
        check(str_contains($e->getMessage(), $needle), $label);
    }
}

function http(string $url, array $options = []): array
{
    global $cookieJar;

    $ch = curl_init($url);
    $headers = $options['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if (isset($options['post'])) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($options['post']));
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => substr((string)$raw, 0, $headerSize),
        'body' => substr((string)$raw, $headerSize),
        'error' => $raw === false ? 'curl failure' : '',
    ];
}

$db = Database::connection();
$cookieJar = sys_get_temp_dir() . '/bk-cookie-' . bin2hex(random_bytes(4)) . '.txt';
$server = null;
$logFile = sys_get_temp_dir() . '/bk-test-server-' . bin2hex(random_bytes(4)) . '.log';
$createdBookingId = 0;
$tempCarId = 0;

try {
    // ---------------------------------------------------------------
    // 1. Phone normalization
    // ---------------------------------------------------------------
    $mpesa = new MpesaService();
    check($mpesa->normalizePhone('0712 345 678') === '254712345678', 'Phone: 07xx local format normalizes');
    check($mpesa->normalizePhone('+254 (712) 345-678') === '254712345678', 'Phone: +254 format normalizes');
    check($mpesa->normalizePhone('712345678') === '254712345678', 'Phone: bare 7xx format normalizes');
    check($mpesa->normalizePhone('0112345678') === '254112345678', 'Phone: 01xx format normalizes');
    check($mpesa->normalizePhone('254712345678') === '254712345678', 'Phone: 254 format is unchanged');

    // ---------------------------------------------------------------
    // 2. Kopo Kopo callback signature (HMAC-SHA256 with the API key)
    // ---------------------------------------------------------------
    $body = '{"data":{"id":"tstqa-1234-5678","type":"incoming_payment"}}';
    check(KopoKopoService::verifySignature($body, hash_hmac('sha256', $body, 'k2_regression_key'), 'k2_regression_key'), 'Kopo Kopo: valid callback signature accepted');
    check(!KopoKopoService::verifySignature($body, hash_hmac('sha256', $body, 'wrong_key'), 'k2_regression_key'), 'Kopo Kopo: forged callback signature rejected');
    check(!KopoKopoService::verifySignature($body, '', 'k2_regression_key'), 'Kopo Kopo: empty callback signature rejected');
    check(!KopoKopoService::verifySignature($body, hash_hmac('sha256', $body, ''), ''), 'Kopo Kopo: no API key means no callback is trusted');
    check(KopoKopoService::formatPhone('0712 345 678') === '+254712345678', 'Kopo Kopo: phone sent as +254 format');

    // ---------------------------------------------------------------
    // 3. Booking creation, availability and conflict handling
    // ---------------------------------------------------------------
    $db->exec("DELETE FROM bookings WHERE booking_ref LIKE 'TSTQA%'");
    $db->exec("DELETE FROM payments WHERE reference LIKE 'TSTQA%'");
    $db->exec("DELETE FROM cars WHERE slug = 'qa-maintenance-car'");

    $car = $db->query("SELECT id, name, price_per_day, status FROM cars WHERE status = 'available' ORDER BY id LIMIT 1")->fetch();
    if (!$car) {
        fail('Booking: no available car exists for the integration test');
    } else {
        $carId = (int)$car['id'];
        $pickup = date('Y-m-d H:i:s', strtotime('+500 days 09:00'));
        $return = date('Y-m-d H:i:s', strtotime('+503 days 09:00'));
        $ref = 'TSTQA' . strtoupper(bin2hex(random_bytes(3)));
        $token = bin2hex(random_bytes(16));
        $expectedTotal = 3 * (float)$car['price_per_day'];

        $bookingService = BookingService::make();
        $createdBookingId = $bookingService->create([
            'booking_ref' => $ref,
            'public_token_hash' => hash('sha256', $token),
            'public_token_created_at' => date('Y-m-d H:i:s'),
            'car_id' => $carId,
            'first_name' => 'QA',
            'last_name' => 'Regression',
            'id_number' => 'QA0000001',
            'driving_license_number' => 'QADL0001',
            'email' => 'tstqa.booking@example.com',
            'phone' => '254700000001',
            'pickup_location' => 'JKIA Terminal 1A',
            'dropoff_location' => 'Nairobi CBD',
            'pickup_date' => $pickup,
            'return_date' => $return,
            'driver_option' => 'self_drive',
            'total_days' => 3,
            'total_price' => $expectedTotal,
            'terms_accepted' => 1,
            'terms_accepted_at' => date('Y-m-d H:i:s'),
            'damage_accepted' => 1,
            'damage_accepted_at' => date('Y-m-d H:i:s'),
        ]);

        $row = $bookingService->find($createdBookingId);
        check($row !== null && $row['booking_ref'] === $ref, 'Booking: created row can be read back');
        check((int)$row['total_days'] === 3, 'Booking: day count persisted');
        check(abs((float)$row['total_price'] - $expectedTotal) < 0.01, 'Booking: total price persisted');
        check($row['status'] === 'pending', 'Booking: new booking starts pending');
        check($bookingService->findByPublicToken($ref, $token) !== null, 'Booking: correct public token resolves the booking');
        check($bookingService->findByPublicToken($ref, 'wrong-token') === null, 'Booking: wrong public token is rejected');

        check(!$bookingService->isCarAvailable($carId, $pickup, $return), 'Booking: booked car is unavailable for the same window');
        check($bookingService->hasBookingConflict($carId, $pickup, $return), 'Booking: conflict detected for overlapping window');
        check($bookingService->conflictingBookingRef($carId, $pickup, $return) === $ref, 'Booking: conflicting reference is reported');
        check($bookingService->hasBookingConflict($carId, date('Y-m-d H:i:s', strtotime('+520 days')), date('Y-m-d H:i:s', strtotime('+523 days'))) === false, 'Booking: distant dates stay bookable');

        $availability = $bookingService->availabilityForPeriod($pickup, $return);
        check(isset($availability[$carId]) && $availability[$carId]['available'] === false, 'Availability: booked car flagged unavailable');

        $searchResults = $bookingService->searchAdmin(['q' => $ref]);
        check(
            array_filter($searchResults, static fn(array $b): bool => $b['booking_ref'] === $ref) !== [],
            'Admin: booking text search finds the created booking'
        );

        expect_throws(
            static fn() => $bookingService->create([
                'booking_ref' => 'TSTQAOVERLAP',
                'car_id' => $carId,
                'first_name' => 'QA',
                'last_name' => 'Overlap',
                'id_number' => 'QA0000002',
                'driving_license_number' => 'QADL0002',
                'email' => 'tstqa.overlap@example.com',
                'phone' => '254700000002',
                'pickup_location' => 'Nairobi',
                'dropoff_location' => 'Nairobi',
                'pickup_date' => $pickup,
                'return_date' => $return,
                'driver_option' => 'self_drive',
                'total_days' => 3,
                'total_price' => $expectedTotal,
            ]),
            'booked for part of the selected period',
            'Booking: overlapping booking is refused'
        );

        $paymentService = PaymentService::make();
        check($paymentService->latestForBooking($createdBookingId) === null, 'Payment: new booking has no payment yet');
        check($paymentService->completedTotalForBooking($createdBookingId) === 0.0, 'Payment: completed total starts at zero');

        $payRef = 'TSTQAPAY' . strtoupper(bin2hex(random_bytes(3)));
        $deposit = round($expectedTotal * 0.3, 2);
        $paymentId = $paymentService->createKopoKopo($createdBookingId, '254700000001', 'tstqa.booking@example.com', $deposit, $payRef, 'deposit');
        $paymentRow = $paymentService->findByReference($payRef);
        check($paymentRow !== null && $paymentRow['status'] === 'pending' && $paymentRow['gateway'] === 'kopokopo', 'Payment: Kopo Kopo prompt is stored as pending');
        $k2Id = strtolower('tstqa-' . bin2hex(random_bytes(8)));
        check($paymentService->attachKopoKopoId($paymentId, $k2Id), 'Payment: Kopo Kopo payment id is attached');
        check(($paymentService->findByCheckoutId($k2Id)['id'] ?? 0) == $paymentId, 'Payment: payment is found by its Kopo Kopo id');
        check($paymentService->latestPendingKopoKopoForBooking($createdBookingId) !== null, 'Payment: pending prompt is visible for the double-prompt guard');
        check($paymentService->markCompleted($k2Id, 'TSTQARCPT1', 'Paid', '{}'), 'Payment: successful M-Pesa payment marks payment completed');
        check(abs($paymentService->completedTotalForBooking($createdBookingId) - $deposit) < 0.01, 'Payment: completed total reflects the deposit');
        check(!$paymentService->markCompleted($k2Id, 'TSTQARCPT1', 'Paid', '{}'), 'Payment: duplicate completion callback is ignored');
        check(!$paymentService->markFailed($k2Id, 'K2_FAILED', 'Late failure', '{}'), 'Payment: a late failure cannot undo a completed payment');

        $failedRef = $payRef . 'F';
        $failedId = $paymentService->createKopoKopo($createdBookingId, '254700000001', 'tstqa.booking@example.com', 500, $failedRef, 'other');
        $paymentService->attachKopoKopoId($failedId, $k2Id . 'f');
        check($paymentService->markFailed($k2Id . 'f', 'K2_FAILED', 'Request cancelled by user', '{}'), 'Payment: failed M-Pesa payment is recorded');
        $failedRow = $paymentService->findByReference($failedRef);
        check($failedRow['status'] === 'failed', 'Payment: failed M-Pesa payment keeps failed status');
        check(abs($paymentService->completedTotalForBooking($createdBookingId) - $deposit) < 0.01, 'Payment: failed charge does not change the completed total');

        $paymentSearch = $paymentService->searchAdmin(['q' => $payRef]);
        check(
            array_filter($paymentSearch, static fn(array $p): bool => $p['reference'] === $payRef) !== [],
            'Admin: payment text search finds the payment'
        );

        // Maintenance vehicles are refused even without a conflicting booking.
        $db->exec("INSERT INTO cars (category_id, name, slug, brand, model, year, transmission, fuel_type, seats, doors, price_per_day, chauffeur_fee_per_day, plate_number, location, description, status, featured)
                   SELECT category_id, 'QA Maintenance Car', 'qa-maintenance-car', 'QA', 'Maintenance', 2020, 'automatic', 'petrol', 5, 4, 1000, 0, 'QA000QA', 'Nairobi', 'Regression fixture.', 'maintenance', 0
                   FROM cars ORDER BY id LIMIT 1");
        $tempCarId = (int)$db->lastInsertId();
        expect_throws(
            static fn() => $bookingService->create([
                'booking_ref' => 'TSTQAMAINT',
                'car_id' => $tempCarId,
                'first_name' => 'QA',
                'last_name' => 'Maintenance',
                'id_number' => 'QA0000003',
                'driving_license_number' => 'QADL0003',
                'email' => 'tstqa.maint@example.com',
                'phone' => '254700000003',
                'pickup_location' => 'Nairobi',
                'dropoff_location' => 'Nairobi',
                'pickup_date' => $pickup,
                'return_date' => $return,
                'driver_option' => 'self_drive',
                'total_days' => 3,
                'total_price' => 3000,
            ]),
            'not currently available for booking',
            'Booking: maintenance vehicle refused'
        );
    }

    // ---------------------------------------------------------------
    // 4. HTTP flow: CSRF, validation, availability API
    // ---------------------------------------------------------------
    $port = 8123;
    $server = proc_open(
        'php -S 127.0.0.1:' . $port . ' -t public_html public_html/index.php',
        [1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
        $pipes,
        dirname(__DIR__)
    );
    check(is_resource($server), 'HTTP: test server started');

    $base = 'http://127.0.0.1:' . $port;
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = http($base . '/book');
        if ($probe['status'] === 200) { $ready = true; break; }
        usleep(100000);
    }
    check($ready, 'HTTP: booking page responds');

    if ($ready) {
        $page = http($base . '/book');
        check($page['status'] === 200, 'HTTP: GET /book returns 200');
        preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $page['body'], $m);
        $csrf = $m[1] ?? '';
        check($csrf !== '', 'HTTP: booking form carries a CSRF token');

        $future = date('Y-m-d\T09:00', strtotime('+600 days'));
        $futureReturn = date('Y-m-d\T09:00', strtotime('+603 days'));

        $noToken = http($base . '/book', ['post' => [
            'car_id' => (string)($carId ?? 0),
            'first_name' => 'QA',
            'last_name' => 'Flow',
            'id_number' => 'QA100',
            'email' => 'tstqa.flow@example.com',
            'phone' => '0712345678',
            'pickup_location' => 'Nairobi',
            'dropoff_location' => 'Nairobi',
            'pickup_date' => $future,
            'return_date' => $futureReturn,
            'driver_option' => 'self_drive',
            'driving_license_number' => 'QADL100',
            'terms_agree' => '1',
            'damage_agree' => '1',
        ]]);
        check($noToken['status'] === 302, 'HTTP: POST without CSRF token is redirected');
        check(stripos($noToken['headers'], '/book') !== false, 'HTTP: missing-CSRF redirect returns to booking page');

        $invalid = http($base . '/book', ['post' => [
            'csrf_token' => $csrf,
            'car_id' => (string)($carId ?? 0),
            'first_name' => '',
            'last_name' => 'Flow',
            'id_number' => 'QA100',
            'email' => 'tstqa.flow@example.com',
            'phone' => '0712345678',
            'pickup_location' => 'Nairobi',
            'dropoff_location' => 'Nairobi',
            'pickup_date' => $future,
            'return_date' => $futureReturn,
            'driver_option' => 'self_drive',
            'driving_license_number' => 'QADL100',
            'terms_agree' => '1',
            'damage_agree' => '1',
        ]]);
        check($invalid['status'] === 302, 'HTTP: invalid booking is redirected, not saved');
        $withErrors = http($base . '/book');
        check(str_contains($withErrors['body'], 'First name is required.'), 'HTTP: validation error is shown to the customer');

        $past = http($base . '/book', ['post' => [
            'csrf_token' => $csrf,
            'car_id' => (string)($carId ?? 0),
            'first_name' => 'QA',
            'last_name' => 'Flow',
            'id_number' => 'QA100',
            'email' => 'tstqa.flow@example.com',
            'phone' => '0712345678',
            'pickup_location' => 'Nairobi',
            'dropoff_location' => 'Nairobi',
            'pickup_date' => '2020-01-01T09:00',
            'return_date' => '2020-01-03T09:00',
            'driver_option' => 'self_drive',
            'driving_license_number' => 'QADL100',
            'terms_agree' => '1',
            'damage_agree' => '1',
        ]]);
        check($past['status'] === 302, 'HTTP: past-date booking is redirected, not saved');
        $flowBookings = (int)$db->query("SELECT COUNT(*) FROM bookings WHERE email = 'tstqa.flow@example.com'")->fetchColumn();
        check($flowBookings === 0, 'HTTP: no booking row was created by rejected requests');

        $availability = http(
            $base . '/book/availability?pickup=' . rawurlencode(date('Y-m-d\T09:00', strtotime('+700 days')))
            . '&return=' . rawurlencode(date('Y-m-d\T09:00', strtotime('+702 days')))
        );
        $payload = json_decode($availability['body'], true);
        check($availability['status'] === 200 && ($payload['ok'] ?? false) === true, 'HTTP: availability API accepts a valid window');
        check(isset($payload['cars']) && is_array($payload['cars']), 'HTTP: availability API returns per-car state');

        $badOrder = http($base . '/book/availability?pickup=2030-01-03T09:00&return=2030-01-01T09:00');
        check($badOrder['status'] === 422, 'HTTP: availability API rejects reversed dates');

        $pastWindow = http($base . '/book/availability?pickup=2019-01-01T09:00&return=2019-01-03T09:00');
        check($pastWindow['status'] === 422, 'HTTP: availability API rejects past dates');
    }
} finally {
    if (is_resource($server)) {
        $status = proc_get_status($server);
        $pid = (int)($status['pid'] ?? 0);
        if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
            @exec('taskkill /F /T /PID ' . $pid . ' 2>NUL');
        } else {
            proc_terminate($server);
        }
        @proc_close($server);
    }

    if ($createdBookingId > 0) {
        $db->exec("DELETE FROM payments WHERE booking_id = " . $createdBookingId);
        $db->exec('DELETE FROM bookings WHERE id = ' . $createdBookingId);
    }
    $db->exec("DELETE FROM payments WHERE reference LIKE 'TSTQA%'");
    $db->exec("DELETE FROM bookings WHERE booking_ref LIKE 'TSTQA%'");
    $db->exec("DELETE FROM bookings WHERE email LIKE 'tstqa.%'");
    if ($tempCarId > 0) {
        $db->exec('DELETE FROM cars WHERE id = ' . $tempCarId);
    }
    $db->exec("DELETE FROM cars WHERE slug = 'qa-maintenance-car'");

    @unlink($cookieJar);
    @unlink($logFile);
}

foreach ($passes as $p) echo "PASS  {$p}\n";
foreach ($failures as $f) echo "FAIL  {$f}\n";
$total = count($passes) + count($failures);
echo "\nResult: " . (count($failures) ? 'FAILED' : 'PASSED') . " — {$total} checks, " . count($failures) . " failed.\n";
exit(count($failures) ? 1 : 0);
