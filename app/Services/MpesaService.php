<?php
declare(strict_types=1);

/**
 * MpesaService — thin wrapper around Safaricom Daraja's OAuth + STK Push
 * (Lipa Na M-Pesa Online) endpoints. Credentials are read from constants
 * defined in config/config.php, which pull from .env — never from the DB.
 */
final class MpesaService
{
    public function __construct(private ?string $overrideCallbackUrl = null) {}

    /**
     * @throws RuntimeException on any transport/auth failure
     */
    public function getAccessToken(): string
    {
        if (MPESA_CONSUMER_KEY === '' || MPESA_CONSUMER_SECRET === '') {
            throw new RuntimeException('M-Pesa credentials are not configured. Set MPESA_CONSUMER_KEY / MPESA_CONSUMER_SECRET in .env.');
        }

        $url = MPESA_BASE_URL . '/oauth/v1/generate?grant_type=client_credentials';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => MPESA_CONSUMER_KEY . ':' . MPESA_CONSUMER_SECRET,
            CURLOPT_TIMEOUT        => 20,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException("Could not reach M-Pesa (network error): {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode !== 200 || empty($data['access_token'])) {
            throw new RuntimeException('M-Pesa auth failed: ' . ($data['error_description'] ?? $response));
        }

        return $data['access_token'];
    }

    /**
     * Initiate an STK Push (Lipa Na M-Pesa Online) prompt on the customer's phone.
     *
     * @param string $phone      Customer phone, any of 07xx / 01xx / 2547xx / +2547xx
     * @param float  $amount     Amount to charge, in KES (whole numbers only per Daraja)
     * @param string $reference  Account reference shown to the customer (e.g. booking ref)
     * @param string $description Short transaction description
     * @return array{merchant_request_id:string, checkout_request_id:string, customer_message:string}
     * @throws RuntimeException on failure
     */
    public function stkPush(string $phone, float $amount, string $reference, string $description): array
    {
        $token = $this->getAccessToken();
        $timestamp = date('YmdHis');
        $password = base64_encode(MPESA_SHORTCODE . MPESA_PASSKEY . $timestamp);
        $callbackUrl = $this->overrideCallbackUrl ?: (MPESA_CALLBACK_URL ?: base_url('mpesa/callback'));
        $msisdn = $this->normalizePhone($phone);

        $payload = [
            'BusinessShortCode' => MPESA_SHORTCODE,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'TransactionType'   => 'CustomerPayBillOnline',
            'Amount'            => (int) round($amount),
            'PartyA'            => $msisdn,
            'PartyB'            => MPESA_SHORTCODE,
            'PhoneNumber'       => $msisdn,
            'CallBackURL'       => $callbackUrl,
            'AccountReference'  => substr($reference, 0, 12),
            'TransactionDesc'   => substr($description, 0, 13),
        ];

        $ch = curl_init(MPESA_BASE_URL . '/mpesa/stkpush/v1/processrequest');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            // Daraja's sandbox can take a while to answer; the request still
            // counts once it arrives, so wait long enough not to lose the
            // CheckoutRequestID of a prompt that did go out.
            CURLOPT_TIMEOUT        => 45,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($response === false) {
            // Never left this server: definitely not sent.
            if (in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_CONNECT], true)) {
                throw new RuntimeException("Could not reach M-Pesa (network error): {$error}");
            }
            // Timed out or died mid-response: Safaricom may have processed it
            // and sent the prompt anyway. The caller treats this differently.
            throw new MpesaSendUncertain("M-Pesa did not answer after the prompt request was sent: {$error}");
        }

        $data = json_decode($response, true);

        if (!is_array($data)) {
            throw new MpesaSendUncertain('M-Pesa returned an unreadable response; the prompt may still have been sent.');
        }

        // NB: never use empty() here — a successful ResponseCode is the
        // string "0", which empty() counts as a failure.
        if (!isset($data['ResponseCode']) || (string)$data['ResponseCode'] !== '0') {
            $message = $data['errorMessage'] ?? $data['ResponseDescription'] ?? 'Unknown error from M-Pesa.';
            throw new RuntimeException($message . ' (raw: ' . $response . ')');
        }

        return [
            'merchant_request_id' => $data['MerchantRequestID'],
            'checkout_request_id' => $data['CheckoutRequestID'],
            'customer_message'    => $data['CustomerMessage'] ?? 'Check your phone to complete payment.',
        ];
    }

    /**
     * Ask Daraja how an STK Push ended. Used by the status endpoint when the
     * callback has not arrived yet (slow or unreachable callback URL), the
     * same way the Kopo Kopo flow re-checks incoming_payments.
     *
     * The query endpoint answers HTTP 200 with a final ResultCode once the
     * customer has acted; while the prompt is still open on the phone it
     * answers HTTP 500 with errorCode 500.002.1001 ("being processed").
     *
     * @return array{state:string,result_code:string,result_desc:string,raw:string}
     *   state is 'pending', 'completed' or 'failed'. No receipt number is
     *   returned; the callback supplies it when it arrives.
     * @throws RuntimeException on transport/auth failure (kept as pending)
     */
    public function stkQuery(string $checkoutRequestId): array
    {
        $token = $this->getAccessToken();
        $timestamp = date('YmdHis');
        $password = base64_encode(MPESA_SHORTCODE . MPESA_PASSKEY . $timestamp);

        $payload = [
            'BusinessShortCode' => MPESA_SHORTCODE,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'CheckoutRequestID' => $checkoutRequestId,
        ];

        $ch = curl_init(MPESA_BASE_URL . '/mpesa/stkpushquery/v1/query');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException("Could not reach M-Pesa (network error): {$error}");
        }

        $data = json_decode($response, true);
        $raw = (string)$response;

        if (!is_array($data)) {
            return ['state' => 'pending', 'result_code' => '', 'result_desc' => '', 'raw' => $raw];
        }

        // Final answer: the customer entered a PIN or the prompt ended.
        if (isset($data['ResultCode'])) {
            $code = (string)$data['ResultCode'];
            $desc = (string)($data['ResultDesc'] ?? '');
            // Daraja also answers HTTP 200 with ResultCode 4999 ("The
            // transaction is still under processing") while the customer is
            // still on the prompt. That is not a failure: killing the payment
            // here breaks polling while the PIN entry finishes normally.
            $stillOpen = $code === '4999' || preg_match('/still|processing|pending/i', $desc) === 1;
            return [
                'state'       => $code === '0' ? 'completed' : ($stillOpen ? 'pending' : 'failed'),
                'result_code' => $code,
                'result_desc' => $desc,
                'raw'         => $raw,
            ];
        }

        // Daraja reports an open prompt as an "error"; keep waiting on it.
        // Any other unrecognized answer is also treated as still pending so a
        // transient Daraja problem can never fail a prompt the customer is
        // still holding. Only a real ResultCode ends the payment.
        return ['state' => 'pending', 'result_code' => '', 'result_desc' => '', 'raw' => $raw];
    }

    /**
     * Normalize a Kenyan phone number to the 2547XXXXXXXX format Daraja expects.
     */
    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '254' . substr($digits, 1);
        } elseif (str_starts_with($digits, '7') || str_starts_with($digits, '1')) {
            $digits = '254' . $digits;
        } elseif (str_starts_with($digits, '254')) {
            // already correct
        }

        return $digits;
    }
}

/**
 * Thrown when the STK request was dispatched but the answer never came back
 * (timeout, dropped connection, unreadable body). The prompt may be on the
 * customer's phone even though we have no CheckoutRequestID to track it, so
 * the payment row is kept pending instead of marked failed.
 */
final class MpesaSendUncertain extends RuntimeException {}
