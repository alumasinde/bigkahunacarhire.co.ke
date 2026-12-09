<?php
declare(strict_types=1);

final class BookingController
{
    public function create(): void
    {
        $carService = CarService::make();
        $preselectedCarId = isset($_GET['car']) ? (int) $_GET['car'] : null;

        $seoPages = SeoService::make()->all(false);
        $locationShortcuts = [];
        foreach ($seoPages as $page) {
            if (!in_array(($page['page_type'] ?? ''), ['location', 'airport'], true)) continue;
            $name = trim((string)($page['name'] ?? ''));
            if ($name === '') continue;
            $locationShortcuts[$name] = $name;
        }

        view('booking', [
            'seo'               => seo_for('booking'),
            'cars'              => $carService->search(),
            'carId'             => $preselectedCarId,
            'locationShortcuts' => array_slice(array_values($locationShortcuts), 0, 8),
            'pricingConfig'     => PricingService::make()->clientConfig(),
        ]);
    }

    public function availability(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $pickupRaw = trim((string) ($_GET['pickup'] ?? ''));
        $returnRaw = trim((string) ($_GET['return'] ?? ''));

        try {
            $pickup = new DateTime($pickupRaw);
            $return = new DateTime($returnRaw);
        } catch (Throwable) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Please choose valid pickup and return dates.']);
            return;
        }

        if ($return <= $pickup) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Return time must be after pickup time.']);
            return;
        }

        if ($pickup < new DateTime('today')) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Pickup date cannot be in the past.']);
            return;
        }

        // Keep this public endpoint lightweight and bounded. A customer does
        // not need to check a rental period longer than a year on the booking UI.
        if (($return->getTimestamp() - $pickup->getTimestamp()) > (366 * 86400)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Please choose a rental period of one year or less.']);
            return;
        }

        $availability = BookingService::make()->availabilityForPeriod(
            $pickup->format('Y-m-d H:i:s'),
            $return->format('Y-m-d H:i:s')
        );

        echo json_encode([
            'ok' => true,
            'pickup' => $pickup->format('Y-m-d H:i:s'),
            'return' => $return->format('Y-m-d H:i:s'),
            'cars' => $availability,
        ], JSON_UNESCAPED_SLASHES);
    }

    /** Checks a promo code for the booking form (the server re-checks on submit). */
    public function promo(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // Light brake on guessing codes: 20 checks per 10 minutes per visitor.
        if (session_status() === PHP_SESSION_ACTIVE) {
            $window = $_SESSION['promo_checks'] ?? ['since' => time(), 'count' => 0];
            if (time() - (int) $window['since'] > 600) $window = ['since' => time(), 'count' => 0];
            $window['count']++;
            $_SESSION['promo_checks'] = $window;
            if ($window['count'] > 20) {
                http_response_code(429);
                echo json_encode(['ok' => false, 'message' => 'Too many attempts. Please wait a few minutes and try again.']);
                return;
            }
        }

        $days = max(1, min(366, (int) ($_GET['days'] ?? 1)));
        [$promo, $error] = PromoCodeService::make()->validate((string) ($_GET['code'] ?? ''), $days);
        if ($promo === null) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => $error]);
            return;
        }
        echo json_encode([
            'ok' => true,
            'code' => $promo['code'],
            'type' => $promo['discount_type'],
            'value' => (float) $promo['discount_value'],
            'maxDiscount' => $promo['max_discount'] !== null ? (float) $promo['max_discount'] : null,
            'minDays' => (int) $promo['min_days'],
            'label' => PromoCodeService::describe($promo),
        ]);
    }

    public function store(): void
    {
        // A request bigger than post_max_size arrives with an empty $_POST, which
        // would otherwise look like an expired session.
        if (self::postTooLarge()) {
            flash('error', 'Your photos were too large to send. Please use files under 5 MB each and try again.');
            redirect('book');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
            flash('error', 'Your session expired, please try again.');
            redirect('book');
        }

        $errors = $this->validate($_POST);
        $documents = BookingDocumentService::make();
        if (BookingDocumentService::enabled()) {
            $errors += array_map(static fn($m) => $m . ' Please choose the file again.', $documents->validate($_FILES));
            if (BookingDocumentService::required()) {
                if (!BookingDocumentService::hasFile($_FILES, 'id_document')) {
                    $errors['id_document'] = 'Please upload a photo of your ID or passport.';
                }
                if (($_POST['driver_option'] ?? '') !== 'with_driver' && !BookingDocumentService::hasFile($_FILES, 'driving_licence')) {
                    $errors['driving_licence'] = 'Please upload a photo of your driving licence.';
                }
            }
        }

        if (!empty($errors)) {
            $_SESSION['old_input'] = $_POST;
            $_SESSION['errors'] = $errors;
            redirect('book');
        }

        $carService = CarService::make();
        $bookingService = BookingService::make();
        $publicToken = bin2hex(random_bytes(32));
        $car = $carService->find((int) $_POST['car_id']);
        if (!$car) {
            flash('error', 'Selected car could not be found.');
            redirect('book');
        }

        $pickup = new DateTime($_POST['pickup_date']);
        $return = new DateTime($_POST['return_date']);
        $days = PricingService::rentalDays($pickup->format('Y-m-d H:i:s'), $return->format('Y-m-d H:i:s'));

        if (!$bookingService->isCarAvailable((int) $car['id'], $pickup->format('Y-m-d H:i:s'), $return->format('Y-m-d H:i:s'))) {
            $_SESSION['old_input'] = $_POST;
            $_SESSION['errors'] = ['car_id' => 'This vehicle is not available for the selected dates. Please choose another available vehicle or change your dates.'];
            flash('error', 'That vehicle has just become unavailable for those dates. We kept your details — choose another available vehicle or change your dates.');
            redirect('book');
        }

        $driverOption = $_POST['driver_option'] === 'with_driver' ? 'with_driver' : 'self_drive';
        $isQuote = car_is_quote($car);

        // Quote-priced vehicles are booked as a quote request: the team sets
        // the price on the booking before any payment can be taken.
        $promo = null;
        $promoInput = PromoCodeService::normalize((string) ($_POST['promo_code'] ?? ''));
        if ($promoInput !== '' && !$isQuote) {
            [$promo, $promoError] = PromoCodeService::make()->validate($promoInput, $days);
            if ($promo === null) {
                $_SESSION['old_input'] = $_POST;
                $_SESSION['errors'] = ['promo_code' => $promoError];
                flash('error', $promoError . ' Remove the code or try another one.');
                redirect('book');
            }
        }

        $price = null;
        $totalPrice = 0.0;
        if (!$isQuote) {
            $price = PricingService::make()->quote(
                (float) $car['price_per_day'],
                $driverOption === 'with_driver' ? $carService->effectiveChauffeurFee($car) : 0.0,
                $days,
                $driverOption === 'with_driver',
                $promo
            );
            $totalPrice = $price['total'];
        }

        $firstName = trim($_POST['first_name']);
        $lastName = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $phoneRaw = trim($_POST['phone']);
        $normalizedPhone = (new MpesaService())->normalizePhone($phoneRaw);

        // Booking is guest-first. Existing customer accounts are linked when
        // the phone number matches, but a new customer is not forced to create
        // an account or receive a temporary password just to book a car.
        $customer = CustomerService::make()->findByPhone($normalizedPhone);
        $customerId = $customer ? (int) $customer['id'] : null;

        try {
            $bookingId = $bookingService->create([
            'booking_ref'            => booking_reference(),
            'public_token_hash'     => hash('sha256', $publicToken),
            'public_token_created_at'=> date('Y-m-d H:i:s'),
            'user_id'                => Auth::id(),
            'customer_id'            => $customerId,
            'car_id'                 => $car['id'],
            'first_name'             => $firstName,
            'last_name'              => $lastName,
            'id_number'              => trim($_POST['id_number']),
            'driving_license_number' => trim($_POST['driving_license_number'] ?? ''),
            'email'                  => $email,
            'phone'                  => $normalizedPhone,
            'whatsapp_opt_in'        => !empty($_POST['whatsapp_opt_in']) ? 1 : 0,
            'pickup_location'        => trim($_POST['pickup_location']),
            'dropoff_location'       => trim($_POST['dropoff_location']),
            'pickup_date'            => $pickup->format('Y-m-d H:i:s'),
            'return_date'            => $return->format('Y-m-d H:i:s'),
            'driver_option'          => $driverOption,
            'total_days'             => $days,
            'total_price'            => $totalPrice,
            'subtotal_price'         => $price['subtotal'] ?? null,
            'discount_amount'        => $price['discount_amount'] ?? 0,
            'discount_label'         => $price['discount_label'] ?? null,
            'promo_code_id'          => $price['promo_code_id'] ?? null,
            'promo_code'             => $price['promo_code'] ?? null,
            'promo_discount'         => $price['promo_discount'] ?? 0,
            'quote_status'           => $isQuote ? 'pending' : 'none',
            'notes'                  => trim($_POST['notes'] ?? ''),
            'terms_accepted'         => 1,
            'terms_accepted_at'      => date('Y-m-d H:i:s'),
            'damage_accepted'        => 1,
            'damage_accepted_at'     => date('Y-m-d H:i:s'),
        ]);
        } catch (Throwable $e) {
            error_log('[BOOKING CREATE ERROR] ' . $e->getMessage());
            $_SESSION['old_input'] = $_POST;
            $message = $e->getMessage() ?: 'We could not create the booking. Please try again.';
            if (str_starts_with($message, 'Promo code:')) {
                $_SESSION['errors'] = ['promo_code' => substr($message, 12)];
            }
            if (stripos($message, 'booked for part of the selected period') !== false || stripos($message, 'not currently available for booking') !== false) {
                $_SESSION['errors'] = ['car_id' => 'This vehicle is not available for the selected dates. Please choose another available vehicle or change your dates.'];
                $message = 'That vehicle has just become unavailable for those dates. We kept your details — choose another available vehicle or change your dates.';
            }
            flash('error', $message);
            redirect('book');
        }

        if (BookingDocumentService::enabled()) {
            try {
                $documents->storeForBooking($bookingId, $_FILES);
            } catch (Throwable $e) {
                // The booking stands; the customer can upload again from their booking page.
                error_log('[BOOKING DOCUMENTS] ' . $e->getMessage());
            }
        }

        $booking = $bookingService->find($bookingId);
        if ($booking) {
            AuditService::make()->log('booking.created', 'New booking request created.', $bookingId, 'booking', $bookingId, ['booking_ref' => $booking['booking_ref']]);
        }
        $notifications = NotificationService::make();
        $booking['public_url'] = base_url('booking/' . rawurlencode($booking['booking_ref']) . '/' . $publicToken);
        $notifications->notifyBookingCreated($booking);
        // Partner cars: remember the owner, commission and driver part now.
        try {
            PartnerService::make()->snapshotBooking((int)$bookingId, isset($price['chauffeur_subtotal']) ? (float)$price['chauffeur_subtotal'] : null);
        } catch (Throwable $e) {
            error_log('[PARTNER SNAPSHOT] ' . $e->getMessage());
        }
        $notifications->notifyAdminNewBooking($booking);
        $_SESSION['last_booking_id'] = $bookingId;
        $_SESSION['last_booking_token'] = $publicToken;
        flash('success', $isQuote
            ? "Quote request received! Your reference is {$booking['booking_ref']}. We will send your quotation via phone, WhatsApp or email shortly."
            : "Booking received! Your reference is {$booking['booking_ref']}. Our team will confirm via phone or email shortly.");
        redirect('book/confirmation?id=' . $bookingId);
    }

    public function publicAccess(string $bookingRef, string $token): void
    {
        $booking=BookingService::make()->findByPublicToken($bookingRef,$token);
        if(!$booking){
            http_response_code(404);
            view('404',['seo'=>seo_for('home')]);
            return;
        }
        $payment=PaymentService::make()->latestForBooking((int)$booking['id']);
        $paid=PaymentService::make()->completedTotalForBooking((int)$booking['id']);
        $balance=max(0,round((float)$booking['total_price']-$paid,2));
        $depositPct=max(1,min(100,(float)setting('payments','deposit_percentage','30')));
        $depositTarget=round((float)$booking['total_price']*($depositPct/100),2);
        $nextPayment=max(0,round(min($balance,max(0,$depositTarget-$paid)),2));
        $nextPaymentPurpose=$nextPayment>0 ? 'deposit' : ($balance>0 ? 'balance' : 'paid');
        if($nextPaymentPurpose==='balance') $nextPayment=$balance;
        view('booking-status',[
            'seo'=>array_merge(seo_for('booking'),['robots'=>'noindex,nofollow','title'=>'Booking '.$booking['booking_ref'].' | '.setting('general','site_name')]),
            'booking'=>$booking,'payment'=>$payment,'paid'=>$paid,'balance'=>$balance,
            'publicToken'=>$token,
            'mpesaEnabled'=>PaymentController::promptAvailable(),
            'depositPct'=>$depositPct,'depositTarget'=>$depositTarget,'nextPayment'=>$nextPayment,'nextPaymentPurpose'=>$nextPaymentPurpose,
            'manualPending'=>(bool)(PaymentService::make()->latestPendingManualForBooking((int)$booking['id'])['mpesa_receipt_number'] ?? false),
            'trackerUrl'=>base_url('booking/'.rawurlencode($booking['booking_ref']).'/'.rawurlencode($token)),
        ]);
    }

    public function confirmation(): void
    {
        $bookingId = (int) ($_GET['id'] ?? 0);
        $booking = $bookingId ? BookingService::make()->find($bookingId) : null;
        $publicToken = trim((string)($_GET['token'] ?? ''));
        $owned = $booking && (
            (CustomerAuth::check() && (int)$booking['customer_id'] === (int)CustomerAuth::id())
            || (isset($_SESSION['last_booking_id']) && (int)$_SESSION['last_booking_id'] === $bookingId)
            || BookingService::make()->verifyPublicTokenForBooking($bookingId, $publicToken)
        );
        if ($booking && !$owned) {
            http_response_code(403);
            view('404', ['seo'=>seo_for('home')]);
            return;
        }

        view('booking-confirmation', [
            'seo'          => array_merge(seo_for('booking'), ['robots' => 'noindex, nofollow']),
            'booking'      => $booking,
            'mpesaEnabled' => PaymentController::promptAvailable(),
            'mpesaDescription' => setting(
                'payments',
                'checkout_description',
                'Pay with M-Pesa: we send a payment prompt to your phone and you enter your M-Pesa PIN to confirm.'
            ),
            'depositPct'   => max(1, min(100, (float) setting('payments', 'deposit_percentage', '30'))),
            'payment' => $booking ? PaymentService::make()->latestForBooking($bookingId) : null,
            'publicToken' => $publicToken !== '' ? $publicToken : (($bookingId === (int)($_SESSION['last_booking_id'] ?? 0)) ? (string)($_SESSION['last_booking_token'] ?? '') : ''),
        ]);
    }

    /**
     * Printable/downloadable payment receipt. Only reachable once a payment
     * has actually completed — an unpaid or pending booking has nothing to
     * show a receipt for.
     */
    public function receipt(int $bookingId): void
    {
        $booking = BookingService::make()->find($bookingId);
        $publicToken = trim((string)($_GET['token'] ?? ''));
        $owned = $booking && (
            (CustomerAuth::check() && (int)$booking['customer_id'] === (int)CustomerAuth::id())
            || (isset($_SESSION['last_booking_id']) && (int)$_SESSION['last_booking_id'] === $bookingId)
            || BookingService::make()->verifyPublicTokenForBooking($bookingId, $publicToken)
        );

        if (!$booking || !$owned) {
            http_response_code(403);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        $payment = PaymentService::make()->latestCompletedForBooking($bookingId);
        if (!$payment) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('receipt', [
            'booking' => $booking,
            'payment' => $payment,
            'isAdmin' => false,
            'backUrl' => base_url('book/confirmation?id=' . $bookingId . ($publicToken !== '' ? '&token=' . rawurlencode($publicToken) : '')),
        ]);
    }

    public function receiptPayment(int $bookingId, int $paymentId): void
    {
        $booking = BookingService::make()->find($bookingId);
        $publicToken = trim((string)($_GET['token'] ?? ''));
        $owned = $booking && (
            (CustomerAuth::check() && (int)$booking['customer_id'] === (int)CustomerAuth::id())
            || (isset($_SESSION['last_booking_id']) && (int)$_SESSION['last_booking_id'] === $bookingId)
            || BookingService::make()->verifyPublicTokenForBooking($bookingId, $publicToken)
        );

        if (!$booking || !$owned) {
            http_response_code(403);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        $payment = PaymentService::make()->findById($paymentId);
        if (!$payment || (int)$payment['booking_id'] !== $bookingId || ($payment['status'] ?? '') !== 'completed') {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('receipt', [
            'booking' => $booking,
            'payment' => $payment,
            'isAdmin' => false,
            'backUrl' => base_url('book/confirmation?id=' . $bookingId . ($publicToken !== '' ? '&token=' . rawurlencode($publicToken) : '')),
        ]);
    }

    private static function postTooLarge(): bool
    {
        $limit = trim((string) ini_get('post_max_size'));
        $bytes = (int) $limit;
        $unit = strtolower(substr($limit, -1));
        $bytes *= match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };
        return $_SERVER['REQUEST_METHOD'] === 'POST' && $bytes > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $bytes;
    }

    /** Customer uploads ID / licence later from their private booking page. */
    public function uploadDocuments(string $bookingRef, string $token): void
    {
        $back = 'booking/' . rawurlencode($bookingRef) . '/' . rawurlencode($token);
        if (self::postTooLarge()) {
            flash('error', 'Those files were too large. Please use files under 5 MB each.');
            redirect($back);
        }
        if (!verify_csrf()) {
            flash('error', 'Your session expired, please try again.');
            redirect($back);
        }
        $booking = BookingService::make()->findByPublicToken($bookingRef, $token);
        if (!$booking || !BookingDocumentService::enabled() || in_array($booking['status'], ['completed', 'cancelled'], true)) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }
        $service = BookingDocumentService::make();
        $errors = $service->validate($_FILES);
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect($back);
        }
        if (!BookingDocumentService::hasFile($_FILES, 'id_document') && !BookingDocumentService::hasFile($_FILES, 'driving_licence')) {
            flash('error', 'Choose a photo or PDF to upload.');
            redirect($back);
        }
        $saved = $service->storeForBooking((int) $booking['id'], $_FILES);
        AuditService::make()->log('booking.documents.uploaded', 'Customer uploaded ' . $saved . ' document(s).', (int) $booking['id'], 'booking', (int) $booking['id']);
        flash('success', 'Thank you, your documents were uploaded securely.');
        redirect($back);
    }

    private function validate(array $input): array
    {
        $errors = [];

        if (empty($input['car_id'])) $errors['car_id'] = 'Please select a car.';
        if (empty($input['first_name'])) $errors['first_name'] = 'First name is required.';
        if (empty($input['last_name'])) $errors['last_name'] = 'Last name is required.';
        if (empty($input['id_number'])) $errors['id_number'] = 'National ID / Passport number is required.';
        if (empty($input['email']) || !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid email address is required.';
        }
        if (empty($input['phone'])) $errors['phone'] = 'Phone number is required.';
        if (empty($input['pickup_location'])) $errors['pickup_location'] = 'Pickup location is required.';
        if (empty($input['dropoff_location'])) $errors['dropoff_location'] = 'Drop-off location is required.';
        if (empty($input['terms_agree'])) $errors['terms_agree'] = 'Please accept the rental terms to continue.';
        if (empty($input['damage_agree'])) $errors['damage_agree'] = 'Please confirm you accept responsibility for damage as described.';

        $driverOption = $input['driver_option'] ?? 'self_drive';
        if (!in_array($driverOption, ['self_drive', 'with_driver'], true)) {
            $errors['driver_option'] = 'Please choose a driving option.';
        }
        if ($driverOption === 'self_drive' && empty($input['driving_license_number'])) {
            $errors['driving_license_number'] = 'A valid driving licence number is required for self-drive.';
        }

        if (empty($input['pickup_date']) || empty($input['return_date'])) {
            $errors['dates'] = 'Pickup and return dates are required.';
        } else {
            try {
                $pickup = new DateTime($input['pickup_date']);
                $return = new DateTime($input['return_date']);
                if ($return <= $pickup) {
                    $errors['dates'] = 'Return date must be after the pickup date.';
                }
                if ($pickup < new DateTime('today')) {
                    $errors['dates'] = 'Pickup date cannot be in the past.';
                }
            } catch (Exception) {
                $errors['dates'] = 'Please provide valid dates.';
            }
        }

        return $errors;
    }
}
