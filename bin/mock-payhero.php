<?php
declare(strict_types=1);

/**
 * Mock Pay Hero API for local end-to-end testing.
 *
 *   php -S 127.0.0.1:8126 bin/mock-payhero.php
 *
 * Point the app at it with PAYHERO_BASE_URL=http://127.0.0.1:8126 and any
 * non-empty PAYHERO_USERNAME / PAYHERO_PASSWORD / PAYHERO_CHANNEL_ID.
 *
 * Control endpoints (no auth):
 *   GET /?state=auto_complete|hang|fail   behaviour for the NEXT pushes
 *   GET /?requests                        JSON list of received API calls
 *   GET /?txns                            JSON map of reference -> txn
 *   GET /?advance=REF                     force a txn to its final state
 *
 * Modes:
 *   auto_complete : QUEUED for the first 2 status polls, then SUCCESS
 *   hang          : stays QUEUED forever (zombie prompt)
 *   fail          : FAILED on the first status poll
 */

$stateFile = sys_get_temp_dir() . '/mock-payhero-state.json';
$state = is_file($stateFile) ? (json_decode((string)file_get_contents($stateFile), true) ?: []) : [];
$state += ['mode' => 'auto_complete', 'seq' => 0, 'txns' => [], 'requests' => []];

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$query = [];
parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $query);

$save = function () use (&$state, $stateFile) {
    file_put_contents($stateFile, json_encode($state));
};

$json = function (array $data, int $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    return true;
};

// ---- control endpoints -------------------------------------------------
if ($uri === '/' || $uri === '/index.php') {
    if (isset($query['state'])) {
        $state['mode'] = (string)$query['state'];
        $save();
        return $json(['ok' => true, 'mode' => $state['mode']]);
    }
    if (isset($query['requests'])) {
        return $json($state['requests']);
    }
    if (isset($query['txns'])) {
        return $json($state['txns']);
    }
    if (isset($query['advance'])) {
        $ref = (string)$query['advance'];
        if (isset($state['txns'][$ref])) {
            $state['txns'][$ref]['force_final'] = true;
            $save();
            return $json(['ok' => true]);
        }
        return $json(['error' => 'unknown reference'], 404);
    }
    return $json(['ok' => true, 'mock' => 'payhero', 'mode' => $state['mode']]);
}

// ---- auth check ---------------------------------------------------------
$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (!str_starts_with($auth, 'Basic ') || base64_decode(substr($auth, 6)) === '') {
    return $json(['error_code' => 'unauthorized', 'error_message' => 'invalid credentials', 'status_code' => 401], 401);
}
$decoded = (string)base64_decode(substr($auth, 6));
if (!str_contains($decoded, ':')) {
    return $json(['error_code' => 'unauthorized', 'error_message' => 'invalid credentials', 'status_code' => 401], 401);
}

// ---- POST /api/v2/payments ----------------------------------------------
if ($uri === '/api/v2/payments' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $state['seq']++;
    $ref = 'PH' . strtoupper(substr(md5((string)$state['seq'] . microtime()), 0, 8));
    $checkoutId = 'ws_CO_MOCK' . str_pad((string)$state['seq'], 10, '0', STR_PAD_LEFT);
    $state['txns'][$ref] = [
        'reference'           => $ref,
        'CheckoutRequestID'   => $checkoutId,
        'external_reference'  => (string)($body['external_reference'] ?? ''),
        'phone_number'        => (string)($body['phone_number'] ?? ''),
        'amount'              => (float)($body['amount'] ?? 0),
        'channel_id'          => (int)($body['channel_id'] ?? 0),
        'mode'                => $state['mode'],
        'polls'               => 0,
        'force_final'         => false,
        'receipt'             => 'PH' . strtoupper(substr(md5($ref), 0, 8)) . 'X',
    ];
    $state['requests'][] = ['op' => 'payments', 'ref' => $ref, 'body' => $body, 'at' => date('H:i:s')];
    $save();
    return $json([
        'success'           => true,
        'status'            => 'QUEUED',
        'reference'         => $ref,
        'CheckoutRequestID' => $checkoutId,
    ], 201);
}

// ---- GET /api/v2/transaction-status -------------------------------------
if ($uri === '/api/v2/transaction-status') {
    $ref = (string)($query['reference'] ?? '');
    // Also allow lookup by the stored CheckoutRequestID or MPESA receipt.
    $txn = $state['txns'][$ref] ?? null;
    if (!$txn) {
        foreach ($state['txns'] as $t) {
            if ($t['CheckoutRequestID'] === $ref || $t['receipt'] === $ref) {
                $txn = $t;
                break;
            }
        }
    }
    if (!$txn) {
        return $json(['error_code' => 'resource_not_found', 'error_message' => 'transaction with the given reference not found', 'status_code' => 404], 404);
    }

    $txn['polls']++;
    $state['requests'][] = ['op' => 'status', 'ref' => $ref, 'at' => date('H:i:s')];

    $final = match (true) {
        $txn['force_final']                       => 'SUCCESS',
        $txn['mode'] === 'fail'                    => 'FAILED',
        $txn['mode'] === 'hang'                    => 'QUEUED',
        $txn['mode'] === 'auto_complete' && $txn['polls'] >= 3 => 'SUCCESS',
        default                                  => 'QUEUED',
    };

    $state['txns'][$txn['reference']] = $txn;
    $save();

    return $json([
        'transaction_date'      => date('c'),
        'provider'              => 'm-pesa',
        'success'               => $final === 'SUCCESS',
        'merchant'              => 'Mock Merchant',
        'phone_number'          => $txn['phone_number'],
        'amount'                => $txn['amount'],
        'payment_reference'     => '',
        'third_party_reference' => $final === 'SUCCESS' ? $txn['receipt'] : '',
        'status'                => $final,
        'reference'             => $txn['reference'],
        'CheckoutRequestID'     => $txn['CheckoutRequestID'],
        'provider_reference'    => $final === 'SUCCESS' ? $txn['receipt'] : '',
        'external_reference'    => $txn['external_reference'],
    ]);
}

return $json(['error' => 'not found: ' . $uri], 404);
