<?php
declare(strict_types=1);

/**
 * Release-time gateway connectivity check.
 *
 * Confirms the configured payment credentials actually work, without
 * moving money: Paystack runs an initialize + verify against its API
 * (test mode by default) and M-Pesa requests a Daraja OAuth token.
 *
 * Guard rails:
 *   - Live Paystack keys are refused unless --force is passed.
 *   - Production M-Pesa is refused unless --force is passed.
 *
 *   php bin/check-gateways.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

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

$force = in_array('--force', $argv, true);
$failed = false;

echo "Gateway check — " . strtoupper(APP_ENV) . " environment\n";

// --- Paystack -------------------------------------------------------
$paystackKey = PAYSTACK_SECRET_KEY;
if ($paystackKey === '') {
    echo "SKIP  Paystack: PAYSTACK_SECRET_KEY is not set\n";
} elseif (!str_starts_with($paystackKey, 'sk_test_') && !$force) {
    echo "REFUSED Paystack: a live secret key is configured. Pass --force to test it.\n";
    $failed = true;
} else {
    try {
        $client = new PaystackClient();
        $reference = 'GATEWAYCHECK-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
        $init = $client->initialize(
            'gateway-check@example.com',
            10000,
            $reference,
            base_url('book'),
            ['source' => 'gateway-check']
        );

        if (empty($init['authorization_url'])) {
            throw new RuntimeException('initialize returned no authorization_url');
        }
        echo "OK    Paystack initialize accepted (test reference created)\n";

        $verify = $client->verify($reference);
        $status = (string)($verify['status'] ?? 'unknown');
        if (!in_array($status, ['abandoned', 'pending', 'failed', 'success', 'ongoing'], true)) {
            throw new RuntimeException('verify returned unexpected status: ' . $status);
        }
        echo "OK    Paystack verify works (transaction status: {$status})\n";
    } catch (Throwable $e) {
        echo 'FAIL  Paystack: ' . $e->getMessage() . "\n";
        $failed = true;
    }
}

// --- M-Pesa ---------------------------------------------------------
if (MPESA_CONSUMER_KEY === '' || MPESA_CONSUMER_SECRET === '') {
    echo "SKIP  M-Pesa: consumer key/secret not configured\n";
} elseif (MPESA_ENV === 'production' && !$force) {
    echo "REFUSED M-Pesa: production credentials. Pass --force to test them.\n";
    $failed = true;
} else {
    try {
        (new MpesaService())->getAccessToken();
        echo 'OK    M-Pesa OAuth token acquired (' . MPESA_ENV . ")\n";
    } catch (Throwable $e) {
        echo 'FAIL  M-Pesa: ' . $e->getMessage() . "\n";
        $failed = true;
    }
}

echo $failed ? "\nResult: FAILED\n" : "\nResult: PASSED\n";
exit($failed ? 1 : 0);
