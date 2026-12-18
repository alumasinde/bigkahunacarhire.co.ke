<?php
declare(strict_types=1);

/**
 * Reconcile open STK payments against M-Pesa (Daraja and Pay Hero).
 *
 * The STK callback is best-effort: it can be dropped by a firewall, a
 * timeout on our side, or an interim answer that was once misread. This
 * sweep asks the gateway for the real ending of every open prompt and
 * every row falsely failed by a "still processing" answer, then applies
 * it exactly like a real callback would (booking confirmation, receipts,
 * notifications). Rows are dispatched to Daraja stkquery or Pay Hero's
 * transaction-status by their gateway tag.
 *
 * Safe to run often: stkquery moves no money and every write is
 * idempotent. Recommended: every 5 minutes via cron / Task Scheduler.
 *
 *   php bin/reconcile-stk.php [--minutes=120] [--limit=100]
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

$minutes = 120;
$limit = 100;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--minutes=(\d+)$/', $arg, $m)) {
        $minutes = (int)$m[1];
    } elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = (int)$m[1];
    }
}

$paymentService = PaymentService::make();
$mpesa = new MpesaService();

// Prompts this old can never complete; fail them instead of querying forever.
$expired = $paymentService->expireStaleDarajaPending(20);
if ($expired > 0) {
    echo "EXPIRED {$expired} stale pending payment(s)\n";
}

$rows = $paymentService->reconcilableDaraja($minutes, $limit);

$payHero = new PayHeroService();
$rows = array_merge($rows, $paymentService->reconcilablePayHero($minutes, $limit));

echo 'STK reconcile — ' . count($rows) . " payment(s) to check\n";

$completed = $failed = $open = $errors = 0;
foreach ($rows as $payment) {
    $isPayHero = ($payment['gateway'] ?? '') === 'payhero';
    try {
        $result = $isPayHero
            ? $payHero->queryStatus((string)$payment['checkout_request_id'])
            : $mpesa->stkQuery((string)$payment['checkout_request_id']);
    } catch (Throwable $e) {
        $errors++;
        echo 'ERROR  #' . (int)$payment['id'] . ' booking ' . (int)$payment['booking_id'] . ': ' . $e->getMessage() . "\n";
        continue;
    }
    $paymentService->touch((int)$payment['id']);
    $applied = $isPayHero
        ? $paymentService->applyPayHeroQueryResult($payment, $result)
        : $paymentService->applyDarajaQueryResult($payment, $result);
    if ($applied) {
        $paymentService->afterCompleted((int)$payment['id']);
        $completed++;
        echo 'PAID   #' . (int)$payment['id'] . ' booking ' . (int)$payment['booking_id'] . ' — ' . money((float)$payment['amount']) . " confirmed\n";
    } elseif ($result['state'] === 'failed') {
        $failed++;
        echo 'FAILED #' . (int)$payment['id'] . ' booking ' . (int)$payment['booking_id'] . ' — ' . ($result['result_desc'] ?: 'prompt not completed') . "\n";
    } elseif ($result['state'] === 'completed') {
        $completed++;
        echo 'PAID   #' . (int)$payment['id'] . ' booking ' . (int)$payment['booking_id'] . " — already recorded\n";
    } else {
        $open++;
        echo 'OPEN   #' . (int)$payment['id'] . ' booking ' . (int)$payment['booking_id'] . " — prompt still open\n";
    }
}

echo "Done: {$completed} completed, {$failed} failed, {$open} still open, {$errors} errors\n";
exit($errors > 0 ? 1 : 0);
