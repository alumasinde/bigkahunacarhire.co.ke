<?php
declare(strict_types=1);

/**
 * Kopo Kopo K2 Connect client: M-Pesa STK Push ("incoming payments").
 *
 * Flow: get an OAuth token -> ask Kopo Kopo to send the M-Pesa PIN prompt
 * to the customer's phone -> Kopo Kopo POSTs the result to our callback URL.
 * The result can also be read back with getIncomingPayment().
 *
 * This class only talks to Kopo Kopo. Booking/payment rules live in
 * PaymentController. All keys come from .env (see config/config.php).
 */
final class KopoKopoService
{
    private const USER_AGENT = 'BigKahunaCarHire/1.0';
    private const TOKEN_CACHE = APP_ROOT . '/storage/cache/kopokopo-token.json';

    public function __construct(
        private string $baseUrl = KOPOKOPO_BASE_URL,
        private string $clientId = KOPOKOPO_CLIENT_ID,
        private string $clientSecret = KOPOKOPO_CLIENT_SECRET,
        private string $tillNumber = KOPOKOPO_TILL_NUMBER
    ) {
        $this->baseUrl = rtrim($this->baseUrl, '/');
    }

    /** All keys needed to send a prompt and verify callbacks are present. */
    public static function configured(): bool
    {
        return KOPOKOPO_CLIENT_ID !== ''
            && KOPOKOPO_CLIENT_SECRET !== ''
            && KOPOKOPO_API_KEY !== ''
            && KOPOKOPO_TILL_NUMBER !== ''
            && KOPOKOPO_BASE_URL !== '';
    }

    /** Configured in .env and switched on in Admin > Settings > Payments. */
    public static function enabled(): bool
    {
        return self::configured() && setting('payments', 'enabled', '1') === '1';
    }

    public static function isSandbox(): bool
    {
        return str_contains(KOPOKOPO_BASE_URL, 'sandbox') || KOPOKOPO_ENV !== 'production';
    }

    /**
     * Kopo Kopo signs every callback with HMAC-SHA256 of the raw body, keyed
     * with the application's API key, in the X-KopoKopo-Signature header.
     */
    public static function verifySignature(string $rawBody, string $signature, string $apiKey = KOPOKOPO_API_KEY): bool
    {
        if ($apiKey === '' || $signature === '' || $rawBody === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $rawBody, $apiKey), strtolower(trim($signature)));
    }

    /** 0712345678 / 254712345678 / +254712345678 -> +254712345678 */
    public static function formatPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '254' . substr($digits, 1);
        } elseif (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            $digits = '254' . $digits;
        }
        return '+' . $digits;
    }

    /**
     * Send the M-Pesa PIN prompt. Returns the Kopo Kopo incoming-payment id
     * (taken from the Location header of the 201 response).
     *
     * @param array<string,string|int> $metadata up to 5 key/value pairs
     */
    public function requestPayment(
        string $phone,
        float $amount,
        string $firstName,
        string $lastName,
        string $email,
        array $metadata,
        string $callbackUrl = KOPOKOPO_CALLBACK_URL
    ): string {
        $subscriber = [
            'first_name' => $this->cleanName($firstName, 'Customer'),
            'last_name' => $this->cleanName($lastName, '-'),
            'phone_number' => self::formatPhone($phone),
        ];
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $subscriber['email'] = $email;
        }

        $payload = [
            'payment_channel' => 'M-PESA STK Push',
            'till_number' => $this->tillNumber,
            'subscriber' => $subscriber,
            'amount' => [
                'currency' => 'KES',
                'value' => (string)(int)round($amount),
            ],
            'metadata' => array_slice(array_map('strval', $metadata), 0, 5, true),
            '_links' => ['callback_url' => $callbackUrl],
        ];

        $response = $this->authorizedRequest('POST', '/api/v2/incoming_payments', $payload);
        if ($response['status'] !== 201) {
            throw new RuntimeException('Kopo Kopo did not accept the payment request: ' . $this->errorText($response));
        }

        $location = (string)($response['headers']['location'] ?? '');
        $id = $location !== '' ? basename((string)parse_url($location, PHP_URL_PATH)) : '';
        if (!self::isValidId($id)) {
            throw new RuntimeException('Kopo Kopo did not return a payment reference.');
        }
        return $id;
    }

    /**
     * Read an incoming payment back from Kopo Kopo. Returns the "data" object
     * (same shape as the callback body's "data").
     */
    public function getIncomingPayment(string $id): array
    {
        if (!self::isValidId($id)) {
            throw new InvalidArgumentException('Invalid Kopo Kopo payment id.');
        }
        // Always build the URL ourselves from the configured base: never
        // follow a URL taken from a stored header or a callback body.
        $response = $this->authorizedRequest('GET', '/api/v2/incoming_payments/' . rawurlencode($id));
        if ($response['status'] !== 200 || !is_array($response['json'])) {
            throw new RuntimeException('Kopo Kopo status check failed: ' . $this->errorText($response));
        }
        return (array)($response['json']['data'] ?? []);
    }

    /** Ask for a token without caching it (used by bin/check-gateways.php). */
    public function testConnection(): bool
    {
        return $this->fetchToken()['token'] !== '';
    }

    public static function isValidId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9-]{8,60}$/', $id) === 1;
    }

    // ------------------------------------------------------------------

    private function cleanName(string $name, string $fallback): string
    {
        $name = trim(preg_replace('/[^\p{L}\p{N} \'.-]+/u', '', $name) ?? '');
        return $name !== '' ? mb_substr($name, 0, 50) : $fallback;
    }

    private function errorText(array $response): string
    {
        $json = $response['json'];
        if (is_array($json)) {
            $msg = $json['error_message'] ?? $json['message'] ?? $json['error_description'] ?? $json['error'] ?? null;
            if (is_string($msg) && $msg !== '') {
                return 'HTTP ' . $response['status'] . ' ' . $msg;
            }
        }
        return 'HTTP ' . $response['status'];
    }

    /** Request with a cached token; on 401 refresh the token once and retry. */
    private function authorizedRequest(string $method, string $path, ?array $payload = null): array
    {
        $token = $this->accessToken();
        $response = $this->http($method, $this->baseUrl . $path, $payload, $token);
        if ($response['status'] === 401) {
            $token = $this->accessToken(true);
            $response = $this->http($method, $this->baseUrl . $path, $payload, $token);
        }
        return $response;
    }

    /**
     * Tokens last an hour and Kopo Kopo keeps only one valid token per app,
     * so it is cached on disk and shared between requests.
     */
    private function accessToken(bool $forceRefresh = false): string
    {
        $dir = dirname(self::TOKEN_CACHE);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        $fh = @fopen(self::TOKEN_CACHE, 'c+');
        if ($fh === false) {
            return $this->fetchToken()['token'] ?? '';
        }

        try {
            flock($fh, LOCK_EX);
            $cached = json_decode((string)stream_get_contents($fh), true);
            $key = hash('sha256', $this->baseUrl . '|' . $this->clientId);
            if (!$forceRefresh && is_array($cached)
                && ($cached['key'] ?? '') === $key
                && (int)($cached['expires_at'] ?? 0) > time() + 120
                && ($cached['token'] ?? '') !== '') {
                return (string)$cached['token'];
            }

            $fresh = $this->fetchToken();
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string)json_encode([
                'key' => $key,
                'token' => $fresh['token'],
                'expires_at' => time() + $fresh['expires_in'],
            ]));
            fflush($fh);
            @chmod(self::TOKEN_CACHE, 0600);
            return $fresh['token'];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /** @return array{token:string,expires_in:int} */
    private function fetchToken(): array
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new RuntimeException('Kopo Kopo client id/secret are not set in .env.');
        }

        $response = $this->http('POST', $this->baseUrl . '/oauth/token', [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'client_credentials',
        ], null, true);

        $token = is_array($response['json']) ? (string)($response['json']['access_token'] ?? '') : '';
        if ($response['status'] !== 200 || $token === '') {
            throw new RuntimeException('Kopo Kopo login failed: ' . $this->errorText($response));
        }
        return [
            'token' => $token,
            'expires_in' => max(300, (int)($response['json']['expires_in'] ?? 3600)),
        ];
    }

    /** @return array{status:int,headers:array<string,string>,json:mixed,body:string} */
    private function http(string $method, string $url, ?array $payload, ?string $token, bool $form = false): array
    {
        if (!str_starts_with($url, 'https://') && !self::allowInsecureLocal($url)) {
            throw new RuntimeException('Kopo Kopo requires an https:// base URL.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Could not open a connection to Kopo Kopo.');
        }

        $headers = ['Accept: application/json', 'User-Agent: ' . self::USER_AGENT];
        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $responseHeaders = [];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ];

        if ($payload !== null) {
            if ($form) {
                $headers[] = 'Content-Type: application/x-www-form-urlencoded';
                $options[CURLOPT_POSTFIELDS] = http_build_query($payload);
            } else {
                $headers[] = 'Content-Type: application/json';
                $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Could not reach Kopo Kopo: ' . $error);
        }

        return [
            'status' => $status,
            'headers' => $responseHeaders,
            'json' => json_decode((string)$body, true),
            'body' => (string)$body,
        ];
    }

    /** Plain http is only allowed for a local test server outside production. */
    private static function allowInsecureLocal(string $url): bool
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        return APP_ENV !== 'production' && in_array($host, ['127.0.0.1', 'localhost'], true);
    }
}
