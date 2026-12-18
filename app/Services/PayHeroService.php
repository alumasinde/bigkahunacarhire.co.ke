<?php
declare(strict_types=1);

/**
 * PayHeroService — thin wrapper around Pay Hero Kenya's aggregated
 * M-Pesa STK Push API (https://docs.payhero.co.ke). Basic-auth, no OAuth
 * dance: POST /api/v2/payments queues the prompt and returns a
 * `reference` we poll via GET /api/v2/transaction-status.
 *
 * The payment row stores Pay Hero's `reference` in checkout_request_id
 * (it is what we poll by) and their Daraja CheckoutRequestID in
 * merchant_request_id. Credentials are read from constants defined in
 * config/config.php, which pull from .env — never from the DB.
 */
final class PayHeroService
{
    public function __construct(
        private string $baseUrl = PAYHERO_BASE_URL,
        private string $username = PAYHERO_USERNAME,
        private string $password = PAYHERO_PASSWORD,
        private string $channelId = PAYHERO_CHANNEL_ID
    ) {
        $this->baseUrl = rtrim($this->baseUrl, '/');
    }

    /** All keys needed to send a prompt are present. */
    public static function configured(): bool
    {
        return PAYHERO_USERNAME !== ''
            && PAYHERO_PASSWORD !== ''
            && PAYHERO_CHANNEL_ID !== '';
    }

    /** Configured in .env and payments are switched on in Settings. */
    public static function enabled(): bool
    {
        return self::configured() && setting('payments', 'enabled', '1') === '1';
    }

    /**
     * Queue an M-Pesa PIN prompt on the customer's phone.
     *
     * @param string $phone             Customer phone, normalized 2547XXXXXXXX
     * @param float  $amount            Whole KES
     * @param string $externalReference Our unique id echoed back in callbacks
     *                                  (we send the payment id, e.g. "BKH-42")
     * @param string $customerName      Optional name shown on the prompt
     * @return array{reference:string, checkout_request_id:string}
     * @throws RuntimeException on API/transport failure
     * @throws PayHeroSendUncertain when the answer was lost after dispatch
     */
    public function stkPush(string $phone, float $amount, string $externalReference, string $customerName = ''): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Pay Hero is not configured. Set PAYHERO_USERNAME, PAYHERO_PASSWORD and PAYHERO_CHANNEL_ID in .env.');
        }

        // Pay Hero expects the local 07xx format, not the 254 international one.
        $msisdn = $this->normalizePhone($phone);
        $localPhone = str_starts_with($msisdn, '254') ? '0' . substr($msisdn, 3) : $msisdn;

        $payload = [
            'amount'             => (int) round($amount),
            'phone_number'       => $localPhone,
            'channel_id'         => (int) $this->channelId,
            'provider'           => 'm-pesa',
            'external_reference' => $externalReference,
            'callback_url'       => PAYHERO_CALLBACK_URL,
        ];
        if ($customerName !== '') {
            $payload['customer_name'] = mb_substr($customerName, 0, 80);
        }

        $data = $this->request('POST', '/api/v2/payments', $payload, 45, true);

        if (!is_array($data) || empty($data['reference']) || ($data['success'] ?? false) !== true) {
            $message = is_array($data)
                ? ($data['error_message'] ?? $data['message'] ?? 'Unknown error from Pay Hero.')
                : 'Pay Hero returned an unreadable response; the prompt may still have been sent.';
            if (!is_array($data)) {
                throw new PayHeroSendUncertain($message);
            }
            throw new RuntimeException($message);
        }

        return [
            'reference'           => (string) $data['reference'],
            'checkout_request_id' => (string) ($data['CheckoutRequestID'] ?? ''),
        ];
    }

    /**
     * Ask Pay Hero how a queued prompt ended. Their status endpoint answers
     * QUEUED / SUCCESS / FAILED, a much cleaner contract than Daraja's
     * result-code soup, so no interim-answer handling is needed here.
     *
     * @return array{state:string,result_code:string,result_desc:string,receipt:string,raw:string}
     *   state is 'pending', 'completed' or 'failed'. SUCCESS answers carry
     *   the M-Pesa receipt in provider_reference/third_party_reference.
     * @throws RuntimeException on transport/auth failure (kept as pending)
     */
    public function queryStatus(string $reference): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Pay Hero is not configured.');
        }

        $data = $this->request('GET', '/api/v2/transaction-status?reference=' . urlencode($reference), null, 20, false);
        $raw = (string) json_encode($data);

        if (!is_array($data)) {
            return ['state' => 'pending', 'result_code' => '', 'result_desc' => '', 'receipt' => '', 'raw' => $raw];
        }

        $status = strtoupper((string) ($data['status'] ?? ''));
        if ($status === 'SUCCESS') {
            $receipt = (string) ($data['provider_reference'] ?? '');
            if ($receipt === '') {
                $receipt = (string) ($data['third_party_reference'] ?? '');
            }
            return [
                'state'       => 'completed',
                'result_code' => '0',
                'result_desc' => 'M-Pesa payment received via Pay Hero',
                'receipt'     => $receipt,
                'amount'      => (float) ($data['amount'] ?? 0),
                'raw'         => $raw,
            ];
        }
        if ($status === 'FAILED') {
            return [
                'state'       => 'failed',
                'result_code' => 'PH_FAILED',
                'result_desc' => (string) ($data['error_message'] ?? $data['status_reason'] ?? 'The M-Pesa prompt was not completed.'),
                'receipt'     => '',
                'raw'         => $raw,
            ];
        }

        // QUEUED, unknown, or 404-ish answers: still waiting on the phone.
        return ['state' => 'pending', 'result_code' => '', 'result_desc' => '', 'receipt' => '', 'raw' => $raw];
    }

    /**
     * Cheap auth probe used by bin/check-gateways.php: a well-formed Basic
     * auth header gets a 404 for a reference that does not exist, while bad
     * credentials get a 401.
     */
    public function checkAuth(): string
    {
        $this->request('GET', '/api/v2/transaction-status?reference=BIGKAHUNA-AUTH-PROBE', null, 15, false);
        return 'ok';
    }

    private function request(string $method, string $path, ?array $payload, int $timeout, bool $uncertainOnLostResponse): ?array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($this->username . ':' . $this->password),
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            if (in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_CONNECT], true)) {
                throw new RuntimeException("Could not reach Pay Hero (network error): {$error}");
            }
            // Timed out or died mid-response: the request may have been
            // processed anyway, so the caller must not assume it failed.
            if ($uncertainOnLostResponse) {
                throw new PayHeroSendUncertain("Pay Hero did not answer after the prompt request was sent: {$error}");
            }
            throw new RuntimeException("Could not reach Pay Hero (network error): {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode === 401 || $httpCode === 403) {
            throw new RuntimeException('Pay Hero authentication failed: check PAYHERO_USERNAME / PAYHERO_PASSWORD.');
        }
        // A 404 on the status endpoint means "transaction not found", a
        // normal answer for a reference that has not landed yet — surface it
        // as data rather than an exception.
        if ($httpCode >= 500) {
            throw new RuntimeException('Pay Hero server error ' . $httpCode . ': ' . mb_substr((string)$response, 0, 300));
        }

        return is_array($data) ? $data : null;
    }

    /**
     * Normalize a Kenyan phone number to the 2547XXXXXXXX format.
     * Kept identical to MpesaService::normalizePhone so both gateways accept
     * the same input.
     */
    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '254' . substr($digits, 1);
        } elseif (str_starts_with($digits, '7') || str_starts_with($digits, '1')) {
            $digits = '254' . $digits;
        }

        return $digits;
    }
}

/**
 * Thrown when the STK request was dispatched but the answer never came back
 * (timeout, dropped connection, unreadable body). The prompt may be on the
 * customer's phone even though we have no reference to track it, so the
 * payment row is kept pending instead of marked failed.
 */
final class PayHeroSendUncertain extends RuntimeException {}
