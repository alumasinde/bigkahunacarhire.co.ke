<?php
declare(strict_types=1);

/**
 * LOCAL TEST ONLY: mock Safaricom Daraja API for end-to-end STK testing.
 *
 * Run:  php -S 127.0.0.1:8124 bin/mock-daraja.php
 * Then point the app at it via env: MPESA_BASE_URL=http://127.0.0.1:8124
 *
 * Scenarios (set via POST /__control {"mode":"..."}):
 *   auto_complete - stkquery answers 4999 twice then ResultCode 0
 *   hang          - stkquery always 4999 "still under processing" (zombie)
 *   cancel        - stkquery answers 4999 twice then ResultCode 1032
 *   reject_send   - processrequest itself is rejected by Daraja
 *   send_timeout  - processrequest hangs 60s (lost send response)
 *
 * GET /__log returns every request the mock received.
 */

$stateFile = __DIR__ . '/.daraja-mock-state.json';

function state_load(string $file): array
{
    $s = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    return is_array($s) ? $s : ['mode' => 'auto_complete', 'queries_before_final' => 2, 'checkouts' => [], 'log' => []];
}

function state_save(string $file, array $state): void
{
    file_put_contents($file, json_encode($state, JSON_PRETTY_PRINT));
}

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

$state = state_load($stateFile);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$state['log'][] = ['t' => date('H:i:s'), 'method' => $method, 'path' => $path];

if ($path === '/__control' && $method === 'POST') {
    $new = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $state = array_merge($state, $new);
    if (!empty($new['reset'])) {
        $state['checkouts'] = [];
        $state['log'] = [];
    }
    state_save($stateFile, $state);
    out(['ok' => true, 'state' => ['mode' => $state['mode']]]);
}

if ($path === '/__log') {
    state_save($stateFile, $state);
    out($state['log']);
}

if ($method === 'GET' && str_contains($path, '/oauth/v1/generate')) {
    state_save($stateFile, $state);
    out(['access_token' => 'mock-token-' . bin2hex(random_bytes(4)), 'expires_in' => '3599']);
}

if ($method === 'POST' && str_contains($path, '/mpesa/stkpush/v1/processrequest')) {
    if ($state['mode'] === 'send_timeout') {
        state_save($stateFile, $state);
        sleep(60); // past the app's 45s cURL timeout: response is lost
        out(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_LATE', 'MerchantRequestID' => 'mr_LATE']);
    }
    if ($state['mode'] === 'reject_send') {
        state_save($stateFile, $state);
        out(['requestId' => 'rej-' . time(), 'errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500);
    }
    $cid = 'ws_CO_MOCK_' . strtoupper(bin2hex(random_bytes(4)));
    $state['checkouts'][$cid] = ['queries' => 0, 'created' => time()];
    state_save($stateFile, $state);
    out([
        'MerchantRequestID'   => 'mr_' . bin2hex(random_bytes(4)),
        'CheckoutRequestID'   => $cid,
        'ResponseCode'        => '0',
        'ResponseDescription' => 'Success. Request accepted for processing',
        'CustomerMessage'     => 'Success. Request accepted for processing',
    ]);
}

if ($method === 'POST' && str_contains($path, '/mpesa/stkpushquery/v1/query')) {
    $body = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $cid = (string)($body['CheckoutRequestID'] ?? '');
    if (!isset($state['checkouts'][$cid])) {
        $state['checkouts'][$cid] = ['queries' => 0, 'created' => time()];
    }
    $state['checkouts'][$cid]['queries']++;
    $n = $state['checkouts'][$cid]['queries'];
    state_save($stateFile, $state);

    $processing = [
        'ResponseCode' => '1',
        'ResponseDescription' => 'The service request is processed unsuccessfully.',
        'ResultCode' => '4999',
        'ResultDesc' => 'The transaction is still under processing.',
    ];

    if ($state['mode'] === 'hang' || $n <= (int)$state['queries_before_final']) {
        out($processing);
    }
    if ($state['mode'] === 'cancel') {
        out([
            'ResponseCode' => '0',
            'ResponseDescription' => 'The service request has been accepted successfully',
            'ResultCode' => '1032',
            'ResultDesc' => 'Request cancelled by user',
        ]);
    }
    out([
        'ResponseCode' => '0',
        'ResponseDescription' => 'The service request has been accepted successfully',
        'ResultCode' => '0',
        'ResultDesc' => 'The service request is successfully processed.',
    ]);
}

state_save($stateFile, $state);
out(['errorCode' => '404', 'errorMessage' => 'Not found'], 404);
