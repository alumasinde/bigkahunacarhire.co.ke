<?php
declare(strict_types=1);

final class PaymentController
{
    private function bookingOwnedOrToken(array $booking, ?string $token = null): bool
    {
        if (CustomerAuth::check() && (int)$booking['customer_id'] === (int)CustomerAuth::id()) return true;
        if (isset($_SESSION['last_booking_id']) && (int)$_SESSION['last_booking_id'] === (int)$booking['id']) return true;
        return $token !== null && $token !== '' && BookingService::make()->verifyPublicTokenForBooking((int)$booking['id'], $token);
    }

    /**
     * Which gateway sends the M-Pesa PIN prompt: 'kopokopo', 'daraja',
     * 'payhero' or null when none is usable. The admin picks under
     * Settings > Payments; 'auto' prefers Kopo Kopo, falls back to Daraja,
     * then Pay Hero (the original order, Pay Hero added last).
     */
    private function promptProvider(): ?string
    {
        $kopoKopo = KopoKopoService::enabled();
        $daraja = $this->stkAvailable();
        $payHero = PayHeroService::enabled();

        return match (setting('payments', 'stk_provider', 'auto')) {
            'kopokopo' => $kopoKopo ? 'kopokopo' : null,
            'daraja'   => $daraja ? 'daraja' : null,
            'payhero'  => $payHero ? 'payhero' : null,
            default    => $kopoKopo ? 'kopokopo' : ($daraja ? 'daraja' : ($payHero ? 'payhero' : null)),
        };
    }

    /** An M-Pesa PIN prompt can be sent through at least one gateway. */
    public static function promptAvailable(): bool
    {
        return (new self())->promptProvider() !== null;
    }

    /**
     * Manual M-Pesa (customer pays the Till / Paybill / phone number, then
     * submits the transaction code for staff to verify). Works without any
     * Daraja or Kopo Kopo API keys.
     */
    public static function manualAvailable(): bool
    {
        $number = preg_replace('/\D+/', '', (string)setting('mpesa', 'manual_recipient_phone', ''));
        return setting('mpesa', 'manual_enabled', '1') === '1'
            && $number !== ''
            && $number !== '254700000000'; // seed placeholder, never a real number
    }

    /** @return array{type:string,number:string,number_display:string,account:string,name:string} */
    public static function manualDetails(): array
    {
        $type = (string)setting('mpesa', 'manual_type', 'phone');
        if (!in_array($type, ['till', 'paybill', 'phone'], true)) $type = 'phone';
        $number = preg_replace('/\D+/', '', (string)setting('mpesa', 'manual_recipient_phone', ''));
        $display = $number;
        if ($type === 'phone' && preg_match('/^254(\d{3})(\d{3})(\d{3})$/', $number, $m)) {
            $display = '0' . $m[1] . ' ' . $m[2] . ' ' . $m[3];
        }
        return [
            'type' => $type,
            'number' => $number,
            'number_display' => $display,
            'account' => trim((string)setting('mpesa', 'manual_account', '')),
            'name' => trim((string)setting('mpesa', 'manual_recipient_name', '')) ?: (string)setting('general', 'site_name', 'Big Kahuna Car Hire'),
        ];
    }

    /** A prompt payment sent through Safaricom Daraja (not Kopo Kopo/manual). */
    private function isDarajaPrompt(array $payment): bool
    {
        return ($payment['payment_method'] ?? '') === 'stk'
            && in_array((string)($payment['gateway'] ?? ''), ['', 'daraja'], true);
    }

    /**
     * A 'failed' row that was actually an interim "still processing" answer:
     * the prompt may still be open on the phone, so status() keeps querying
     * it instead of trusting the failure. Only rows with a checkout id and a
     * still-processing marker qualify; real failures (cancelled, timeout,
     * wrong PIN) are left alone.
     */
    private function isInterimDarajaFailure(array $payment): bool
    {
        return ($payment['status'] ?? '') === 'failed'
            && !empty($payment['checkout_request_id'])
            && preg_match('/still|processing|pending/i', (string)($payment['result_desc'] ?? '')) === 1
            && (time() - strtotime((string)($payment['created_at'] ?? 'now'))) < self::PROMPT_TTL;
    }

    /** Daraja keys present and not the .env.example placeholders. */
    private function darajaCredentialsUsable(): bool
    {
        return !in_array(MPESA_CONSUMER_KEY, ['', 'your_daraja_consumer_key'], true)
            && !in_array(MPESA_CONSUMER_SECRET, ['', 'your_daraja_consumer_secret'], true)
            && !in_array(MPESA_PASSKEY, ['', 'your_daraja_lipa_na_mpesa_online_passkey'], true)
            && MPESA_SHORTCODE !== '';
    }

    private function stkAvailable(): bool
    {
        return setting('mpesa', 'enabled', '1') === '1'
            && setting('mpesa', 'stk_enabled', '1') === '1'
            && $this->darajaCredentialsUsable();
    }

    /**
     * Determine the next customer payment. The first payment reaches the
     * configured deposit target; once that target is met, the next payment
     * is the remaining rental balance. This keeps the M-Pesa flows
     * consistent and prevents the UI from getting stuck on "Pay Deposit".
     *
     * @return array{amount:float,purpose:string,paid:float,balance:float,deposit_target:float}
     */
    private function customerPaymentDue(array $booking): array
    {
        $total = max(0.0, (float)$booking['total_price']);
        $paid = PaymentService::make()->completedTotalForBooking((int)$booking['id']);
        $depositPct = max(1, min(100, (float)setting('payments', 'deposit_percentage', '30')));
        $depositTarget = round($total * ($depositPct / 100), 2);
        $balance = max(0.0, round($total - $paid, 2));

        if ($balance <= 0.009) {
            return [
                'amount' => 0.0,
                'purpose' => 'paid',
                'paid' => $paid,
                'balance' => 0.0,
                'deposit_target' => $depositTarget,
            ];
        }

        $depositRemaining = max(0.0, round($depositTarget - $paid, 2));
        if ($depositRemaining > 0.009) {
            return [
                'amount' => min($balance, $depositRemaining),
                'purpose' => 'deposit',
                'paid' => $paid,
                'balance' => $balance,
                'deposit_target' => $depositTarget,
            ];
        }

        return [
            'amount' => $balance,
            'purpose' => 'balance',
            'paid' => $paid,
            'balance' => $balance,
            'deposit_target' => $depositTarget,
        ];
    }

    /** Seconds before the customer may ask for a second PIN prompt. */
    private const PROMPT_COOLDOWN = 90;
    /** A prompt older than this is dead: M-Pesa prompts live ~1 minute. */
    private const PROMPT_TTL = 1200;

    /**
     * Customer asks for the M-Pesa PIN prompt on their phone (deposit or
     * remaining balance, whichever is due).
     */
    public function initiate(int $bookingId): void
    {
        if (!verify_csrf()) {
            json_response(['success' => false, 'message' => 'Session expired, please refresh the page.'], 419);
        }

        if (!self::promptAvailable()) {
            json_response([
                'success' => false,
                'message' => 'M-Pesa prompts are not available right now. Please contact us to pay.'
            ], 503);
        }

        $booking = BookingService::make()->find($bookingId);
        if (!$booking) {
            json_response(['success' => false, 'message' => 'Booking not found.'], 404);
        }
        if (!$this->bookingOwnedOrToken($booking, trim((string)($_POST['public_token'] ?? '')))) {
            json_response(['success'=>false,'message'=>'Please open your booking from your customer account or the booking confirmation page.'],403);
        }
        if (in_array($booking['status'], ['completed','cancelled'], true)) {
            json_response(['success' => false, 'message' => 'This booking cannot receive a new payment.'], 409);
        }
        if (booking_quote_pending($booking)) {
            json_response(['success' => false, 'message' => 'Your quotation is still being prepared. We will send the price before any payment is due.'], 409);
        }

        $due = $this->customerPaymentDue($booking);
        if ($due['amount'] <= 0.009) {
            json_response(['success' => false, 'status' => 'paid', 'message' => 'This booking is fully paid. No further payment is required.'], 409);
        }

        $this->sendPrompt($booking, (string)($_POST['phone'] ?? ''), (float)$due['amount'], (string)$due['purpose']);
    }

    /**
     * Staff send the rental-balance prompt from the handover screen. The
     * prompt goes to the phone number typed there (the booking phone by
     * default), so whoever is paying at the counter gets it.
     */
    public function initiateHandoverBalance(int $bookingId): void
    {
        Auth::requirePermission('bookings.manage');

        if (!verify_csrf()) {
            json_response(['success' => false, 'message' => 'Session expired. Please refresh and try again.'], 419);
        }

        $booking = BookingService::make()->find($bookingId);
        if (!$booking) {
            json_response(['success' => false, 'message' => 'Booking not found.'], 404);
        }
        if (booking_quote_pending($booking)) {
            json_response(['success' => false, 'message' => 'Set the quote price on this booking first.'], 409);
        }
        if ($booking['status'] !== 'confirmed') {
            json_response(['success' => false, 'message' => 'Only a confirmed booking can receive the pre-handover balance.'], 409);
        }
        if (!self::promptAvailable()) {
            json_response(['success' => false, 'message' => 'M-Pesa prompts are switched off or not set up. Check Settings > Payments.'], 503);
        }

        $paid = PaymentService::make()->completedTotalForBooking($bookingId);
        $remaining = max(0.0, round((float)$booking['total_price'] - $paid, 2));
        if ($remaining <= 0.009) {
            json_response(['success' => false, 'status' => 'paid', 'message' => 'The rental balance is already fully paid.'], 409);
        }

        $phone = trim((string)($_POST['phone'] ?? ''));
        $this->sendPrompt($booking, $phone !== '' ? $phone : (string)$booking['phone'], $remaining, 'balance');
    }

    /**
     * Send the PIN prompt through Kopo Kopo (or Daraja as a fallback) and
     * answer the browser with the id it should poll. Always exits with JSON.
     */
    private function sendPrompt(array $booking, string $phoneInput, float $dueAmount, string $purpose): never
    {
        $bookingId = (int)$booking['id'];
        $normalized = (new MpesaService())->normalizePhone(trim($phoneInput));
        if (!preg_match('/^254(?:7|1)\d{8}$/', $normalized)) {
            json_response(['success' => false, 'message' => 'Enter a valid Kenyan M-Pesa number, e.g. 0712 345 678.'], 422);
        }

        // M-Pesa only takes whole shillings.
        $amount = (float)max(1, (int)ceil($dueAmount - 0.009));
        $paymentService = PaymentService::make();
        $description = $purpose === 'balance' ? 'Car hire balance payment' : 'Car hire deposit';
        $provider = $this->promptProvider();

        if ($provider === 'daraja') {
            // Same one-prompt-at-a-time rule as Kopo Kopo: while a prompt is
            // still open on the phone, hand it back instead of sending a
            // second one that could double-charge the customer.
            $pending = $paymentService->latestPendingDarajaForBooking($bookingId);
            $pendingAge = $pending ? time() - strtotime((string)$pending['created_at']) : 0;
            $openPrompt = $pending
                && $pending['status'] === 'pending'
                && $pendingAge < self::PROMPT_COOLDOWN;
            if ($pending && !$openPrompt && !empty($pending['checkout_request_id']) && $this->darajaCredentialsUsable()) {
                // A row left by an earlier prompt (stale pending, or falsely
                // failed by an interim answer). Ask Daraja for the real
                // ending before charging again: completed means the money
                // already arrived and must never be re-billed. A genuinely
                // open prompt under the cooldown is resumed; a zombie
                // "still processing" past the cooldown is dead on the phone
                // and falls through to a fresh send below.
                try {
                    $qr = (new MpesaService())->stkQuery((string)$pending['checkout_request_id']);
                    if ($qr['state'] === 'completed') {
                        if ($paymentService->applyDarajaQueryResult($pending, $qr)) {
                            $paymentService->afterCompleted((int)$pending['id']);
                        }
                        json_response(['success' => false, 'status' => 'paid', 'message' => 'This payment has already gone through. Refresh the page to see it.'], 409);
                    }
                    $openPrompt = $qr['state'] === 'pending' && $pendingAge < self::PROMPT_COOLDOWN;
                } catch (Throwable $e) {
                    error_log('[MPESA STK RECHECK] ' . $e->getMessage());
                }
            }
            if ($openPrompt) {
                if (!empty($pending['checkout_request_id'])) {
                    json_response([
                        'success' => true,
                        'resumed' => true,
                        'payment_id' => (int)$pending['id'],
                        'checkout_request_id' => (string)$pending['checkout_request_id'],
                        'message' => 'A payment prompt was already sent to ' . $this->maskPhone((string)$pending['phone']) . '. Check the phone and enter your M-Pesa PIN.',
                    ]);
                }
                // The previous send's answer was lost: the prompt may still
                // be on the phone, so never send a second one. The page polls
                // this payment by id until the callback catches up.
                json_response([
                    'success' => true,
                    'uncertain' => true,
                    'payment_id' => (int)$pending['id'],
                    'message' => 'We are still checking the previous prompt. If it reached ' . $this->maskPhone((string)$pending['phone']) . ', enter your M-Pesa PIN.',
                ]);
            }

            $paymentId = $paymentService->create($bookingId, $normalized, $amount, 'stk', null, $purpose, 'daraja');
            try {
                $result = (new MpesaService())->stkPush(
                    $normalized,
                    (int)$amount,
                    setting('mpesa', 'account_reference_prefix', 'KAHUNA') . '-' . $booking['booking_ref'],
                    $description
                );
                $paymentService->attachCheckoutIds($paymentId, $result['checkout_request_id'], $result['merchant_request_id']);
                json_response([
                    'success' => true,
                    'payment_id' => $paymentId,
                    'checkout_request_id' => $result['checkout_request_id'],
                    'message' => 'Check your phone and enter your M-Pesa PIN to pay ' . money($amount) . '.',
                ]);
            } catch (MpesaSendUncertain $e) {
                // Safaricom may still have sent the prompt; without a
                // CheckoutRequestID we cannot query it, but the callback can
                // still attach. Keep it pending, never claim failure.
                error_log('[MPESA STK UNCERTAIN] booking ' . $bookingId . ': ' . $e->getMessage());
                json_response([
                    'success' => true,
                    'uncertain' => true,
                    'payment_id' => $paymentId,
                    'message' => 'We could not confirm the prompt was sent. If it reached ' . $this->maskPhone($normalized) . ', enter your M-Pesa PIN and we will still record the payment. Otherwise try again in a moment.',
                ]);
            } catch (Throwable $e) {
                error_log('[MPESA STK PUSH ERROR] ' . $e->getMessage());
                $paymentService->markRequestFailed($paymentId, 'Prompt could not be sent');
                if ($pending && !empty($pending['checkout_request_id']) && $pendingAge < self::PROMPT_TTL) {
                    // M-Pesa refused the new prompt while it is still holding
                    // the earlier one ("still being processed"): keep the
                    // customer waiting on that prompt rather than dead-ending.
                    json_response([
                        'success' => true,
                        'resumed' => true,
                        'payment_id' => (int)$pending['id'],
                        'checkout_request_id' => (string)$pending['checkout_request_id'],
                        'message' => 'M-Pesa is still holding your previous prompt. If it reaches ' . $this->maskPhone((string)$pending['phone']) . ', enter your M-Pesa PIN and it will still count.',
                    ]);
                }
                json_response([
                    'success' => false,
                    'message' => APP_ENV === 'production'
                        ? 'We could not send the M-Pesa prompt. Please try again in a moment.'
                        : 'M-Pesa error: ' . mb_substr($e->getMessage(), 0, 300),
                ], 502);
            }
        }

        if ($provider === 'payhero') {
            // Same one-prompt-at-a-time rule as the other gateways: while a
            // prompt is still open on the phone, hand it back instead of
            // sending a second one that could double-charge the customer.
            $pending = $paymentService->latestPendingPayHeroForBooking($bookingId);
            $pendingAge = $pending ? time() - strtotime((string)$pending['created_at']) : 0;
            $openPrompt = $pending && $pendingAge < self::PROMPT_COOLDOWN;
            if ($pending && !$openPrompt && !empty($pending['checkout_request_id'])) {
                // A row left by an earlier prompt (stale pending). Ask Pay
                // Hero for the real ending before charging again: SUCCESS
                // means the money already arrived and must never be
                // re-billed; FAILED frees the slot honestly.
                try {
                    $qr = (new PayHeroService())->queryStatus((string)$pending['checkout_request_id']);
                    if ($qr['state'] === 'completed') {
                        if ($paymentService->applyPayHeroQueryResult($pending, $qr)) {
                            $paymentService->afterCompleted((int)$pending['id']);
                        }
                        json_response(['success' => false, 'status' => 'paid', 'message' => 'This payment has already gone through. Refresh the page to see it.'], 409);
                    }
                    if ($qr['state'] === 'failed') {
                        $paymentService->applyPayHeroQueryResult($pending, $qr);
                    }
                } catch (Throwable $e) {
                    error_log('[PAYHERO RECHECK] ' . $e->getMessage());
                }
            }
            if ($openPrompt) {
                if (!empty($pending['checkout_request_id'])) {
                    json_response([
                        'success' => true,
                        'resumed' => true,
                        'payment_id' => (int)$pending['id'],
                        'checkout_request_id' => (string)$pending['checkout_request_id'],
                        'message' => 'A payment prompt was already sent to ' . $this->maskPhone((string)$pending['phone']) . '. Check the phone and enter your M-Pesa PIN.',
                    ]);
                }
                // The previous send's answer was lost: the prompt may still
                // be on the phone, so never send a second one. The page polls
                // this payment by id until the callback catches up.
                json_response([
                    'success' => true,
                    'uncertain' => true,
                    'payment_id' => (int)$pending['id'],
                    'message' => 'We are still checking the previous prompt. If it reached ' . $this->maskPhone((string)$pending['phone']) . ', enter your M-Pesa PIN.',
                ]);
            }

            $paymentId = $paymentService->create($bookingId, $normalized, $amount, 'stk', null, $purpose, 'payhero');
            try {
                $result = (new PayHeroService())->stkPush(
                    $normalized,
                    (int)$amount,
                    'BKH-' . $paymentId,
                    trim((string)($booking['first_name'] ?? '') . ' ' . (string)($booking['last_name'] ?? ''))
                );
                $paymentService->attachCheckoutIds($paymentId, $result['reference'], $result['checkout_request_id']);
                json_response([
                    'success' => true,
                    'payment_id' => $paymentId,
                    'checkout_request_id' => $result['reference'],
                    'message' => 'Check your phone and enter your M-Pesa PIN to pay ' . money($amount) . '.',
                ]);
            } catch (PayHeroSendUncertain $e) {
                // Pay Hero may still have queued the prompt; without its
                // reference we cannot poll it, but the callback still finds
                // the row by our external_reference (BKH-{id}). Keep it
                // pending, never claim failure.
                error_log('[PAYHERO STK UNCERTAIN] booking ' . $bookingId . ': ' . $e->getMessage());
                json_response([
                    'success' => true,
                    'uncertain' => true,
                    'payment_id' => $paymentId,
                    'message' => 'We could not confirm the prompt was sent. If it reached ' . $this->maskPhone($normalized) . ', enter your M-Pesa PIN and we will still record the payment. Otherwise try again in a moment.',
                ]);
            } catch (Throwable $e) {
                error_log('[PAYHERO STK PUSH ERROR] ' . $e->getMessage());
                $paymentService->markRequestFailed($paymentId, 'Prompt could not be sent');
                if ($pending && !empty($pending['checkout_request_id']) && $pendingAge < self::PROMPT_TTL) {
                    // Pay Hero refused the new prompt while it may still be
                    // holding the earlier one: keep the customer waiting on
                    // that prompt rather than dead-ending.
                    json_response([
                        'success' => true,
                        'resumed' => true,
                        'payment_id' => (int)$pending['id'],
                        'checkout_request_id' => (string)$pending['checkout_request_id'],
                        'message' => 'M-Pesa is still holding your previous prompt. If it reaches ' . $this->maskPhone((string)$pending['phone']) . ', enter your M-Pesa PIN and it will still count.',
                    ]);
                }
                json_response([
                    'success' => false,
                    'message' => APP_ENV === 'production'
                        ? 'We could not send the M-Pesa prompt. Please try again in a moment.'
                        : 'Pay Hero error: ' . mb_substr($e->getMessage(), 0, 300),
                ], 502);
            }
        }

        // One prompt at a time: a second tap while the customer still has the
        // first PIN prompt open would only produce a confusing double charge
        // request. Hand back the existing prompt so the page keeps waiting.
        $pending = $paymentService->latestPendingKopoKopoForBooking($bookingId);
        if ($pending && !empty($pending['checkout_request_id'])
            && (time() - strtotime((string)$pending['created_at'])) < self::PROMPT_COOLDOWN) {
            json_response([
                'success' => true,
                'resumed' => true,
                'payment_id' => (int)$pending['id'],
                'checkout_request_id' => (string)$pending['checkout_request_id'],
                'message' => 'A payment prompt was already sent to ' . $this->maskPhone((string)$pending['phone']) . '. Check the phone and enter your M-Pesa PIN.',
            ]);
        }

        $reference = 'BK-' . $booking['booking_ref'] . '-' . strtoupper(bin2hex(random_bytes(3)));
        $email = trim((string)($booking['email'] ?? ''));
        $paymentId = $paymentService->createKopoKopo($bookingId, $normalized, $email, $amount, $reference, $purpose);

        try {
            $k2Id = (new KopoKopoService())->requestPayment(
                $normalized,
                $amount,
                (string)($booking['first_name'] ?? ''),
                (string)($booking['last_name'] ?? ''),
                $email,
                [
                    'booking_ref' => (string)$booking['booking_ref'],
                    'payment_id' => (string)$paymentId,
                    'reference' => $reference,
                    'purpose' => $purpose,
                ]
            );
            $paymentService->attachKopoKopoId($paymentId, $k2Id);
        } catch (Throwable $e) {
            error_log('[KOPOKOPO STK ERROR] booking ' . $bookingId . ': ' . $e->getMessage());
            $paymentService->markRequestFailed($paymentId, 'Prompt could not be sent');
            json_response([
                'success' => false,
                'message' => APP_ENV === 'production'
                    ? 'We could not send the M-Pesa prompt. Please check the number and try again in a moment.'
                    : 'Kopo Kopo error: ' . $e->getMessage(),
            ], 502);
        }

        json_response([
            'success' => true,
            'payment_id' => $paymentId,
            'checkout_request_id' => $k2Id,
            'amount' => $amount,
            'message' => 'Check your phone (' . $this->maskPhone($normalized) . ') and enter your M-Pesa PIN to pay ' . money($amount) . '.',
        ]);
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '254')) {
            $digits = '0' . substr($digits, 3);
        }
        return strlen($digits) >= 7 ? substr($digits, 0, 4) . ' ••• ' . substr($digits, -3) : $phone;
    }

    /**
     * Manual fallback: customer pays the configured business number and
     * submits the M-Pesa transaction code. This never claims the payment
     * is verified until staff confirms it.
     */
    public function manualPay(int $bookingId): void
    {
        if (!verify_csrf()) {
            json_response(['success' => false, 'message' => 'Session expired, please refresh the page.'], 419);
        }

        if (!self::manualAvailable()) {
            json_response(['success' => false, 'message' => 'Manual M-Pesa payment is currently unavailable.'], 503);
        }

        $booking = BookingService::make()->find($bookingId);
        if (!$booking) {
            json_response(['success' => false, 'message' => 'Booking not found.'], 404);
        }
        if (!$this->bookingOwnedOrToken($booking, trim((string)($_POST['public_token'] ?? '')))) {
            json_response(['success'=>false,'message'=>'Please open your booking from your customer account or the booking confirmation page.'],403);
        }
        if (in_array($booking['status'], ['completed','cancelled'], true)) {
            json_response(['success' => false, 'message' => 'This booking cannot receive a new payment.'], 409);
        }
        if (booking_quote_pending($booking)) {
            json_response(['success' => false, 'message' => 'Your quotation is still being prepared. We will send the price before any payment is due.'], 409);
        }

        $phone = trim((string)($_POST['phone'] ?? $booking['phone']));
        $receipt = strtoupper(trim((string)($_POST['receipt'] ?? '')));
        $normalized = (new MpesaService())->normalizePhone($phone);

        if (!preg_match('/^254(?:7|1)\d{8}$/', $normalized)) {
            json_response(['success' => false, 'message' => 'Enter a valid Kenyan M-Pesa number.'], 422);
        }

        // Safaricom M-Pesa receipt codes are normally alphanumeric. Keep the
        // validation deliberately conservative and reject overly long input.
        if (!preg_match('/^[A-Z0-9]{8,20}$/', $receipt)) {
            json_response(['success' => false, 'message' => 'Enter the M-Pesa transaction code exactly as shown in your SMS.'], 422);
        }

        $due = $this->customerPaymentDue($booking);
        if ($due['amount'] <= 0.009) {
            json_response(['success' => false, 'message' => 'This booking is fully paid. No further payment is required.'], 409);
        }
        $amount = max(1, (int)ceil($due['amount'] - 0.009)); // same rounding as the amount shown to the customer

        $paymentService = PaymentService::make();
        $payment = $paymentService->latestPendingManualForBooking($bookingId);
        $paymentId = $payment
            ? (int)$payment['id']
            : $paymentService->create(
                $bookingId,
                $normalized,
                $amount,
                'manual',
                setting('mpesa', 'manual_recipient_phone'),
                (string)$due['purpose']
            );

        if (!$paymentService->submitManualReceipt($paymentId, $receipt)) {
            json_response(['success' => false, 'message' => 'Could not submit the transaction code. It may already be under review.'], 409);
        }

        try {
            (new NotificationService())->notifyAdminManualPaymentSubmitted($booking, $amount, $receipt, $normalized);
        } catch (Throwable $e) {
            error_log('[MANUAL PAYMENT ALERT] ' . $e->getMessage());
        }

        json_response([
            'success' => true,
            'payment_id' => $paymentId,
            'status' => 'pending_verification',
            'message' => 'Payment submitted. Our team will verify the M-Pesa transaction before confirming your booking.'
        ]);
    }

    /**
     * Polled by the payment page every few seconds after the prompt is sent.
     * For Kopo Kopo it also asks Kopo Kopo directly (throttled), so the page
     * still updates if the callback is slow or blocked.
     */
    public function status(string $checkoutRequestId): void
    {
        $paymentService = PaymentService::make();
        // 'p{id}' polls by payment id: used when the send answer was lost and
        // no CheckoutRequestID exists yet (MpesaSendUncertain path).
        if (preg_match('/^p(\d+)$/', $checkoutRequestId, $m)) {
            $payment = $paymentService->findById((int)$m[1]);
        } else {
            $payment = $paymentService->findByCheckoutId($checkoutRequestId);
        }
        if (!$payment) {
            json_response(['status' => 'not_found'], 404);
        }
        $booking = BookingService::make()->find((int)$payment['booking_id']);
        $allowed = $booking && (
            (Auth::check() && Auth::can('bookings.manage'))
            || $this->bookingOwnedOrToken($booking, trim((string)($_GET['public_token'] ?? '')))
        );
        if (!$allowed) {
            json_response(['status' => 'forbidden'], 403);
        }

        if ($payment['status'] === 'pending' && ($payment['gateway'] ?? '') === 'kopokopo' && KopoKopoService::configured()) {
            $age = time() - strtotime((string)$payment['created_at']);
            $sinceCheck = time() - strtotime((string)($payment['updated_at'] ?? $payment['created_at']));
            if ($age >= 10 && $sinceCheck >= 8) {
                $paymentService->touch((int)$payment['id']);
                try {
                    $data = (new KopoKopoService())->getIncomingPayment($checkoutRequestId);
                    $this->applyKopoKopoResult($payment, $data, (string)json_encode(['source' => 'status_check', 'data' => $data], JSON_UNESCAPED_SLASHES));
                } catch (Throwable $e) {
                    error_log('[KOPOKOPO STATUS CHECK] ' . $e->getMessage());
                }
                $payment = $paymentService->findByCheckoutId($checkoutRequestId) ?: $payment;
            }
        } elseif (($payment['status'] === 'pending' || $this->isInterimDarajaFailure($payment)) && $this->isDarajaPrompt($payment)) {
            $age = time() - strtotime((string)$payment['created_at']);
            $sinceCheck = time() - strtotime((string)($payment['updated_at'] ?? $payment['created_at']));
            if (empty($payment['checkout_request_id'])) {
                // Uncertain send: nothing to query. Only the callback can
                // still attach it; if it never arrives the row ages out so
                // the customer can try again.
                if ($age > 900) {
                    $paymentService->markRequestFailed((int)$payment['id'], 'Prompt delivery could not be confirmed');
                    $payment = $paymentService->findById((int)$payment['id']) ?: $payment;
                }
            } elseif ($age > self::PROMPT_TTL && $payment['status'] === 'pending') {
                // A prompt this old can never complete (they live about a
                // minute) yet Daraja never finalized it. Fail it honestly
                // instead of waiting on a zombie forever.
                $paymentService->expireStaleDarajaPending();
                $payment = $paymentService->findByCheckoutId((string)$payment['checkout_request_id']) ?: $payment;
            } elseif ($age >= 6 && $sinceCheck >= 5 && $this->darajaCredentialsUsable()) {
                // Daraja equivalent of the Kopo Kopo re-check: ask stkquery,
                // so a payment still confirms when the callback cannot reach
                // us (local testing, firewall, slow Safaricom retry).
                $paymentService->touch((int)$payment['id']);
                try {
                    $result = (new MpesaService())->stkQuery((string)$payment['checkout_request_id']);
                    if ($paymentService->applyDarajaQueryResult($payment, $result)) {
                        $paymentService->afterCompleted((int)$payment['id']);
                    }
                } catch (Throwable $e) {
                    error_log('[MPESA STATUS CHECK] ' . $e->getMessage());
                }
                $payment = $paymentService->findByCheckoutId((string)$payment['checkout_request_id']) ?: $payment;
            }
        } elseif ($payment['status'] === 'pending' && ($payment['gateway'] ?? '') === 'payhero') {
            // Pay Hero equivalent of the Daraja re-check, with a simpler
            // contract: QUEUED / SUCCESS / FAILED, and SUCCESS carries the
            // M-Pesa receipt straight into the row.
            $age = time() - strtotime((string)$payment['created_at']);
            $sinceCheck = time() - strtotime((string)($payment['updated_at'] ?? $payment['created_at']));
            if (empty($payment['checkout_request_id'])) {
                // Uncertain send: nothing to query yet. The callback can
                // still find the row by external_reference (BKH-{id}); if it
                // never arrives the row ages out so the customer can retry.
                if ($age > 900) {
                    $paymentService->markRequestFailed((int)$payment['id'], 'Prompt delivery could not be confirmed');
                    $payment = $paymentService->findById((int)$payment['id']) ?: $payment;
                }
            } elseif ($age > self::PROMPT_TTL) {
                // A prompt this old can never complete (they live about a
                // minute) yet Pay Hero never finalized it. Fail it honestly
                // instead of waiting on a zombie forever.
                $paymentService->expireStaleDarajaPending();
                $payment = $paymentService->findById((int)$payment['id']) ?: $payment;
            } elseif ($age >= 6 && $sinceCheck >= 5 && PayHeroService::configured()) {
                $paymentService->touch((int)$payment['id']);
                try {
                    $result = (new PayHeroService())->queryStatus((string)$payment['checkout_request_id']);
                    if ($paymentService->applyPayHeroQueryResult($payment, $result)) {
                        $paymentService->afterCompleted((int)$payment['id']);
                    }
                } catch (Throwable $e) {
                    error_log('[PAYHERO STATUS CHECK] ' . $e->getMessage());
                }
                $payment = $paymentService->findById((int)$payment['id']) ?: $payment;
            }
        }

        $paid = $paymentService->completedTotalForBooking((int)$payment['booking_id']);
        $booking = BookingService::make()->find((int)$payment['booking_id']) ?: $booking;
        // A row that only holds an interim "still processing" answer is
        // still alive on the phone: report it as pending so the page keeps
        // polling while the stkquery above re-asks Daraja for the real end.
        $displayStatus = $this->isInterimDarajaFailure($payment) ? 'pending' : $payment['status'];
        json_response([
            'status' => $displayStatus,
            'receipt' => $payment['mpesa_receipt_number'],
            'resultDesc' => $payment['status'] === 'failed' ? $this->friendlyFailure((string)$payment['result_desc']) : $payment['result_desc'],
            'booking_status' => (string)$booking['status'],
            'remaining_balance' => max(0.0, round((float)$booking['total_price'] - $paid, 2)),
        ]);
    }

    /** Turn M-Pesa / Kopo Kopo failure text into something a customer can act on. */
    private function friendlyFailure(string $desc): string
    {
        $d = strtolower($desc);
        return match (true) {
            str_contains($d, 'cancel') => 'The M-Pesa prompt was cancelled on the phone. You can try again.',
            str_contains($d, 'insufficient') => 'The M-Pesa balance was not enough for this payment.',
            str_contains($d, 'timeout'), str_contains($d, 'timed out'), str_contains($d, 'no response') => 'The M-Pesa prompt expired before the PIN was entered. You can try again.',
            str_contains($d, 'pin') => 'The M-Pesa PIN was not accepted. You can try again.',
            $desc === '' => 'The payment was not completed. You can try again.',
            default => $desc,
        };
    }

    /**
     * Kopo Kopo posts the STK Push result here. The body is signed with our
     * API key (X-KopoKopo-Signature, HMAC-SHA256). We still re-read the
     * payment from Kopo Kopo before trusting it.
     */
    public function kopoKopoCallback(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $signature = (string)($_SERVER['HTTP_X_KOPOKOPO_SIGNATURE'] ?? '');

        if (!KopoKopoService::verifySignature($raw, $signature)) {
            error_log('[KOPOKOPO CALLBACK] rejected: bad or missing signature');
            json_response(['status' => 'invalid signature'], 401);
        }

        $payload = json_decode($raw, true);
        $data = is_array($payload) ? ($payload['data'] ?? null) : null;
        $k2Id = is_array($data) ? (string)($data['id'] ?? '') : '';
        if (!KopoKopoService::isValidId($k2Id)) {
            json_response(['status' => 'ignored'], 200);
        }

        $payment = PaymentService::make()->findByCheckoutId($k2Id);
        if (!$payment || ($payment['gateway'] ?? '') !== 'kopokopo') {
            // Not ours (or a test from the Kopo Kopo dashboard): accept so it is not retried.
            json_response(['status' => 'ignored'], 200);
        }

        // Prefer Kopo Kopo's own record; fall back to the signed callback body.
        try {
            $fresh = (new KopoKopoService())->getIncomingPayment($k2Id);
            if (!empty($fresh['attributes'])) {
                $data = $fresh;
            }
        } catch (Throwable $e) {
            error_log('[KOPOKOPO CALLBACK] re-check failed, using signed body: ' . $e->getMessage());
        }

        $this->applyKopoKopoResult($payment, $data, $raw);
        json_response(['status' => 'ok'], 200);
    }

    /**
     * Apply a Kopo Kopo incoming-payment record to our payment row. Only a
     * "Success" with the right amount, currency and till completes it.
     */
    private function applyKopoKopoResult(array $payment, array $data, string $raw): void
    {
        if (($payment['status'] ?? '') !== 'pending') {
            return;
        }
        $k2Id = (string)$payment['checkout_request_id'];
        if ((string)($data['id'] ?? $k2Id) !== $k2Id) {
            return;
        }

        $paymentService = PaymentService::make();
        $attributes = (array)($data['attributes'] ?? []);
        $status = strtolower((string)($attributes['status'] ?? ''));
        $event = (array)($attributes['event'] ?? []);
        $resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
        $errors = $event['errors'] ?? null;
        $errorText = is_array($errors) ? implode('; ', array_map('strval', array_filter($errors, 'is_scalar'))) : (string)$errors;

        if ($status === 'failed') {
            $paymentService->markFailed($k2Id, 'K2_FAILED', $errorText !== '' ? $errorText : 'Payment was not completed.', $raw);
            return;
        }
        if ($status !== 'success') {
            return; // Pending: the customer has not finished on the phone yet.
        }

        $receipt = trim((string)($resource['reference'] ?? ''));
        $amount = (float)($resource['amount'] ?? 0);
        $currency = strtoupper((string)($resource['currency'] ?? 'KES'));
        // Kopo Kopo tills look like "K123456"; compare without the K prefix.
        $tillKey = static fn(string $t): string => ltrim(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t) ?? ''), 'K');
        $till = $tillKey((string)($resource['till_number'] ?? ''));
        $ourTill = $tillKey(KOPOKOPO_TILL_NUMBER);
        $resourceStatus = strtolower((string)($resource['status'] ?? 'received'));

        $problem = match (true) {
            $receipt === '' => ['NO_RECEIPT', 'Kopo Kopo reported success without an M-Pesa receipt.'],
            in_array($resourceStatus, ['reversed', 'failed'], true) => ['REVERSED', 'The M-Pesa payment was reversed.'],
            $currency !== 'KES' => ['CURRENCY', 'Payment currency was ' . $currency . ', expected KES.'],
            abs($amount - (float)$payment['amount']) > 0.009 => ['AMOUNT', 'Paid ' . $amount . ' but ' . $payment['amount'] . ' was requested.'],
            $till !== '' && $ourTill !== '' && $till !== $ourTill => ['TILL', 'Payment went to a different till.'],
            default => null,
        };
        if ($problem !== null) {
            error_log('[KOPOKOPO] payment ' . $payment['id'] . ' not accepted: ' . $problem[1]);
            $paymentService->markFailed($k2Id, $problem[0], $problem[1], $raw);
            return;
        }

        if ($paymentService->markCompleted($k2Id, $receipt, 'M-Pesa payment received via Kopo Kopo', $raw)) {
            $this->onPaymentCompleted((int)$payment['id']);
        }
    }

    /**
     * Runs once, for the request that moved a payment to completed: confirms
     * a pending booking and sends the receipts.
     */
    /** Safaricom Daraja STK callback (fallback gateway). */
    public function callback(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        error_log('[MPESA CALLBACK] ' . $raw);
        $payload = json_decode($raw, true);
        $stkCallback = $payload['Body']['stkCallback'] ?? null;

        if (!$stkCallback) {
            json_response(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload'], 400);
        }

        $checkoutRequestId = (string)($stkCallback['CheckoutRequestID'] ?? '');
        $merchantRequestId = (string)($stkCallback['MerchantRequestID'] ?? '');
        $resultCode = (string)($stkCallback['ResultCode'] ?? '1');
        $resultDesc = (string)($stkCallback['ResultDesc'] ?? 'Unknown result');

        $receipt = '';
        $callbackAmount = null;
        $callbackPhone = '';
        foreach (($stkCallback['CallbackMetadata']['Item'] ?? []) as $item) {
            $name = (string)($item['Name'] ?? '');
            if ($name === 'MpesaReceiptNumber') {
                $receipt = (string)($item['Value'] ?? '');
            } elseif ($name === 'Amount') {
                $callbackAmount = (float)($item['Value'] ?? 0);
            } elseif ($name === 'PhoneNumber') {
                $callbackPhone = (string)($item['Value'] ?? '');
            }
        }

        $paymentService = PaymentService::make();
        $payment = $paymentService->findByCheckoutId($checkoutRequestId);
        if (!$payment) {
            // The send answer was lost (MpesaSendUncertain) so this payment
            // has no CheckoutRequestID yet. Attach it now instead of losing
            // the money: match on phone + amount for successes, on "only one
            // untracked send" for failures.
            $orphan = null;
            if ($resultCode === '0' && $callbackPhone !== '' && $callbackAmount !== null) {
                $orphan = $paymentService->findOrphanedDarajaSend(
                    (new MpesaService())->normalizePhone($callbackPhone),
                    $callbackAmount
                );
            } elseif ($resultCode !== '0') {
                $orphan = $paymentService->findSingleRecentOrphanedDaraja();
            }
            if ($orphan) {
                error_log('[MPESA CALLBACK] attaching orphan payment ' . (int)$orphan['id'] . ' to ' . $checkoutRequestId);
                $paymentService->attachCheckoutIds((int)$orphan['id'], $checkoutRequestId, $merchantRequestId);
                // A send falsely marked NOT_SENT goes back to pending first so
                // markCompleted/markFailed below can apply the real result.
                $paymentService->reopenOrphanedSend((int)$orphan['id']);
                $payment = $paymentService->findByCheckoutId($checkoutRequestId);
            }
        }
        if (!$payment) {
            json_response(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        if ($resultCode === '0') {
            if ($receipt === '' || $callbackAmount === null || abs($callbackAmount - (float)$payment['amount']) > 0.009) {
                $paymentService->markFailed($checkoutRequestId, 'AMOUNT', 'M-Pesa callback amount or receipt could not be validated.', $raw);
                json_response(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
            }

            if ($paymentService->markCompleted($checkoutRequestId, $receipt, $resultDesc, $raw)) {
                $paymentService->afterCompleted((int)$payment['id']);
            } else {
                // stkquery may have already confirmed this payment without a
                // receipt number; the callback now supplies it.
                $paymentService->backfillReceipt((int)$payment['id'], $receipt);
            }
        } else {
            $paymentService->markFailed($checkoutRequestId, $resultCode, $resultDesc, $raw);
        }

        json_response(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    /**
     * Pay Hero posts the payment result here as
     * {status:bool, response:{User_Reference, MPESA_Reference, ...}}.
     * The body is unsigned, so it is never trusted for completion: it only
     * tells us which payment to re-check, then the Basic-auth
     * transaction-status endpoint supplies ground truth — the same
     * discipline as the Kopo Kopo re-read, so a forged callback can neither
     * fake a success nor kill a real pending payment.
     */
    public function payHeroCallback(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        error_log('[PAYHERO CALLBACK] ' . $raw);
        $payload = json_decode($raw, true);
        $response = is_array($payload) ? ($payload['response'] ?? null) : null;
        if (!is_array($response)) {
            json_response(['status' => 'ignored'], 200);
        }

        $paymentService = PaymentService::make();

        // We sent external_reference "BKH-{payment_id}" when queueing the
        // prompt; it comes back as User_Reference. That match also rescues
        // sends whose answer was lost (no reference stored yet).
        $payment = null;
        $userRef = (string)($response['User_Reference'] ?? '');
        if (preg_match('/^BKH-(\d+)$/', $userRef, $m)) {
            $candidate = $paymentService->findById((int)$m[1]);
            if ($candidate && ($candidate['gateway'] ?? '') === 'payhero') {
                $payment = $candidate;
            }
        }
        if (!$payment) {
            // Not ours, or a dashboard test: accept so it is not retried.
            json_response(['status' => 'ignored'], 200);
        }

        if (($payment['status'] ?? '') === 'completed') {
            // Already confirmed via status polling; the callback may be the
            // first to bring the M-Pesa receipt.
            $receipt = trim((string)($response['MPESA_Reference'] ?? ''));
            if ($receipt !== '') {
                $paymentService->backfillReceipt((int)$payment['id'], $receipt);
            }
            json_response(['status' => 'ok'], 200);
        }

        // Decide what to ask Pay Hero about. Normally our stored reference
        // (E8UWT7CLUW-style); for a lost send the callback's
        // Transaction_Reference / MPESA_Reference doubles as a queryable
        // reference per their docs, so attach it and query that.
        $apiRef = (string)($payment['checkout_request_id'] ?? '');
        if ($apiRef === '') {
            $apiRef = (string)($response['Transaction_Reference'] ?? '');
            if ($apiRef === '') {
                $apiRef = (string)($response['MPESA_Reference'] ?? '');
            }
            if ($apiRef === '') {
                error_log('[PAYHERO CALLBACK] payment ' . (int)$payment['id'] . ': no reference to verify with');
                json_response(['status' => 'ignored'], 200);
            }
            $paymentService->attachCheckoutIds((int)$payment['id'], $apiRef, '');
            $payment = $paymentService->findById((int)$payment['id']) ?: $payment;
        }

        try {
            $result = (new PayHeroService())->queryStatus($apiRef);
        } catch (Throwable $e) {
            // Cannot verify right now: leave the row pending; the status
            // poller and reconcile sweep will catch the ending instead.
            error_log('[PAYHERO CALLBACK] status re-check failed: ' . $e->getMessage());
            json_response(['status' => 'ok'], 200);
        }

        // Once the API confirms SUCCESS, the callback's MPESA_Reference can
        // supply the receipt when the status answer did not carry one.
        if ($result['state'] === 'completed' && (string)($result['receipt'] ?? '') === '') {
            $result['receipt'] = trim((string)($response['MPESA_Reference'] ?? ''));
        }
        // The API-confirmed amount is checked inside applyPayHeroQueryResult
        // via the result's amount field.
        if ($paymentService->applyPayHeroQueryResult($payment, $result)) {
            $paymentService->afterCompleted((int)$payment['id']);
        }

        json_response(['status' => 'ok'], 200);
    }
}
