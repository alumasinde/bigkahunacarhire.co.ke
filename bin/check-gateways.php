<?php
declare(strict_types=1);

/**
 * Release-time gateway connectivity check.
 *
 * Confirms the configured payment credentials actually work, without
 * moving money: Kopo Kopo and M-Pesa Daraja each log in (OAuth token).
 *
 * Guard rails:
 *   - Production Daraja credentials are refused unless --force is passed.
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

// --- Kopo Kopo (M-Pesa STK Push) ----------------------------------
if (!KopoKopoService::configured()) {
    echo "SKIP  Kopo Kopo: KOPOKOPO_CLIENT_ID / CLIENT_SECRET / API_KEY / TILL_NUMBER not all set
";
} else {
    try {
        // Logging in moves no money, so live keys are fine to check.
        (new KopoKopoService())->testConnection();
        echo 'OK    Kopo Kopo login works (' . (KopoKopoService::isSandbox() ? 'sandbox' : 'live') . ', ' . KOPOKOPO_BASE_URL . ")
";
        echo '      Callback URL: ' . KOPOKOPO_CALLBACK_URL . "
";
        if (APP_ENV === 'production' && KopoKopoService::isSandbox()) {
            echo "WARN  Kopo Kopo is on the sandbox while APP_ENV=production.
";
        }
        if (!str_starts_with(KOPOKOPO_CALLBACK_URL, 'https://')) {
            echo "WARN  KOPOKOPO_CALLBACK_URL is not https; Kopo Kopo cannot reach it.
";
        }
    } catch (Throwable $e) {
        echo 'FAIL  Kopo Kopo: ' . $e->getMessage() . "
";
        $failed = true;
    }
}

// --- Pay Hero (aggregated M-Pesa STK Push) ----------------------------
if (!PayHeroService::configured()) {
    echo "SKIP  Pay Hero: PAYHERO_USERNAME / PAYHERO_PASSWORD / PAYHERO_CHANNEL_ID not all set\n";
} else {
    try {
        // A well-formed Basic-auth header gets a 404 for a reference that
        // does not exist; bad credentials get a 401. No money moves.
        (new PayHeroService())->checkAuth();
        echo 'OK    Pay Hero credentials accepted (' . PAYHERO_BASE_URL . ")\n";
        echo '      Callback URL: ' . PAYHERO_CALLBACK_URL . "\n";
        if (!str_starts_with(PAYHERO_CALLBACK_URL, 'https://')) {
            echo "WARN  PAYHERO_CALLBACK_URL is not https; Pay Hero cannot reach it.\n";
        }
    } catch (Throwable $e) {
        echo 'FAIL  Pay Hero: ' . $e->getMessage() . "\n";
        $failed = true;
    }
}

// --- M-Pesa Daraja (used when selected as the prompt provider) --------
if (setting('payments', 'stk_provider', 'auto') === 'kopokopo') {
    echo "SKIP  M-Pesa Daraja: prompt provider is set to Kopo Kopo only\n";
} elseif (setting('mpesa', 'stk_enabled', '0') !== '1' || setting('mpesa', 'enabled', '0') !== '1') {
    echo "SKIP  M-Pesa Daraja: switched off in Settings > Payments\n";
} elseif (MPESA_CONSUMER_KEY === '' || MPESA_CONSUMER_SECRET === '') {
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
