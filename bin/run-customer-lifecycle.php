<?php
declare(strict_types=1);

/**
 * bin/run-customer-lifecycle.php — customer reminders and follow-ups (cron).
 *
 * Run every 15 minutes, for example in cPanel → Cron Jobs:
 *   /usr/local/bin/php /home/USER/path/to/site/bin/run-customer-lifecycle.php >/dev/null 2>&1
 *
 * Every job is safe to repeat: each message is sent once per booking (the
 * delivery log is checked first), and a database lock stops two runs from
 * overlapping.
 *
 * Email + SMS (always, when switched on in Settings):
 *   - Unfinished booking follow-up: one reminder with a private pay link.
 *   - Review request after a completed rental.
 * WhatsApp (only with the Cloud API and Customer WhatsApp enabled):
 *   - Pickup reminder, payment due, return reminder, review request,
 *     and the WhatsApp copy of the unfinished booking follow-up.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/config.php';
spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/app/Services/' . $class . '.php';
    if (is_file($file)) require_once $file;
});
require_once APP_ROOT . '/includes/Auth.php';

$db = Database::connection();
$lockName = 'bigkahuna_customer_lifecycle';
if ((int) $db->query('SELECT GET_LOCK(' . $db->quote($lockName) . ', 0)')->fetchColumn() !== 1) {
    echo "Customer lifecycle job is already running; skipping this run.\n";
    exit(0);
}

$notifications = NotificationService::make();
$bookings = BookingService::make();
$payments = PaymentService::make();
$sent = ['unfinished' => 0, 'review_direct' => 0, 'pickup' => 0, 'payment_due' => 0, 'return' => 0, 'review_whatsapp' => 0];

/** @return array<int,array> */
function lifecycle_rows(PDO $db, string $sql, array $params = []): array
{
    $s = $db->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
}

/** Runs one job; a failure is logged and never stops the other jobs. */
function lifecycle_job(string $name, callable $job): void
{
    try {
        $job();
    } catch (Throwable $e) {
        error_log("[LIFECYCLE {$name}] " . $e->getMessage());
        echo "  {$name} failed: " . $e->getMessage() . "\n";
    }
}

try {
    // ---- Email + SMS jobs --------------------------------------------------
    lifecycle_job('unfinished_followup', static function () use ($bookings, $notifications, &$sent): void {
        if (setting('notifications', 'unfinished_followup_enabled', '0') !== '1') return;
        $minutes = max(15, (int) setting('notifications', 'unfinished_followup_minutes', '60'));
        foreach ($bookings->unfinishedForFollowup($minutes) as $b) {
            if ($notifications->hasSent((int) $b['id'], 'unfinished_followup') || $notifications->hasSent((int) $b['id'], 'unfinished_booking')) continue;
            $notifications->notifyUnfinishedBooking($b, $bookings->issueFollowupLink($b));
            $sent['unfinished']++;
        }
    });

    lifecycle_job('review_request_direct', static function () use ($db, $notifications, &$sent): void {
        if (setting('reviews', 'review_request_enabled', '0') !== '1') return;
        $delay = max(1, (int) setting('reviews', 'review_request_delay_hours', '24'));
        // Completed between $delay hours and $delay + 48 hours ago, so a missed
        // cron run still catches up but old rentals are never messaged.
        foreach (lifecycle_rows($db,
            "SELECT b.*, c.name AS car_name FROM bookings b JOIN cars c ON c.id = b.car_id
             WHERE b.status = 'completed' AND COALESCE(b.returned_at, b.updated_at) BETWEEN :f AND :t",
            [':f' => date('Y-m-d H:i:s', time() - ($delay + 48) * 3600), ':t' => date('Y-m-d H:i:s', time() - $delay * 3600)]) as $b) {
            if ($notifications->notifyReviewRequestDirect($b)) $sent['review_direct']++;
        }
    });

    // ---- WhatsApp jobs -------------------------------------------------------
    $whatsappOn = setting('notifications', 'whatsapp_enabled', '0') === '1'
        && setting('notifications', 'whatsapp_customer_enabled', '0') === '1'
        && (new WhatsAppService())->provider() === 'cloud_api';

    if ($whatsappOn) {
        lifecycle_job('pickup_reminder', static function () use ($db, $notifications, &$sent): void {
            $hours = max(1, (int) setting('notifications', 'whatsapp_reminder_hours', '24'));
            foreach (lifecycle_rows($db,
                "SELECT b.*, c.name AS car_name FROM bookings b JOIN cars c ON c.id = b.car_id
                 WHERE b.status = 'confirmed' AND b.whatsapp_opt_in = 1 AND b.pickup_date BETWEEN :f AND :t",
                [':f' => date('Y-m-d H:i:s', time() + ($hours - 1) * 3600), ':t' => date('Y-m-d H:i:s', time() + ($hours + 1) * 3600)]) as $b) {
                if (!$notifications->hasSent((int) $b['id'], 'pickup_reminder')) {
                    $notifications->notifyPickupReminder($b);
                    $sent['pickup']++;
                }
            }
        });

        lifecycle_job('payment_due', static function () use ($db, $notifications, $payments, &$sent): void {
            if (setting('notifications', 'whatsapp_payment_due_enabled', '1') !== '1') return;
            $hours = max(1, (int) setting('notifications', 'whatsapp_payment_due_hours', '2'));
            foreach (lifecycle_rows($db,
                "SELECT b.*, c.name AS car_name FROM bookings b JOIN cars c ON c.id = b.car_id
                 WHERE b.status = 'confirmed' AND b.whatsapp_opt_in = 1 AND b.pickup_date BETWEEN :f AND :t",
                [':f' => date('Y-m-d H:i:s', time() + ($hours - 1) * 3600), ':t' => date('Y-m-d H:i:s', time() + ($hours + 1) * 3600)]) as $b) {
                $balance = max(0, round((float) $b['total_price'] - $payments->completedTotalForBooking((int) $b['id']), 2));
                if ($balance > 0 && !$notifications->hasSent((int) $b['id'], 'payment_due')) {
                    $notifications->notifyPaymentDue($b, $balance);
                    $sent['payment_due']++;
                }
            }
        });

        lifecycle_job('return_reminder', static function () use ($db, $notifications, &$sent): void {
            if (setting('notifications', 'whatsapp_return_reminders_enabled', '1') !== '1') return;
            $hours = max(1, (int) setting('notifications', 'whatsapp_return_reminder_hours', '4'));
            foreach (lifecycle_rows($db,
                "SELECT b.*, c.name AS car_name FROM bookings b JOIN cars c ON c.id = b.car_id
                 WHERE b.status = 'ongoing' AND b.whatsapp_opt_in = 1 AND b.return_date BETWEEN :f AND :t",
                [':f' => date('Y-m-d H:i:s', time() + ($hours - 1) * 3600), ':t' => date('Y-m-d H:i:s', time() + ($hours + 1) * 3600)]) as $b) {
                if (!$notifications->hasSent((int) $b['id'], 'return_reminder')) {
                    $notifications->notifyReturnReminder($b);
                    $sent['return']++;
                }
            }
        });

        lifecycle_job('review_request_whatsapp', static function () use ($db, $notifications, &$sent): void {
            if (setting('notifications', 'whatsapp_post_rental_enabled', '1') !== '1') return;
            $delay = max(1, (int) setting('notifications', 'whatsapp_review_delay_hours', '24'));
            foreach (lifecycle_rows($db,
                "SELECT b.*, c.name AS car_name FROM bookings b JOIN cars c ON c.id = b.car_id
                 WHERE b.status = 'completed' AND b.whatsapp_opt_in = 1 AND COALESCE(b.returned_at, b.updated_at) BETWEEN :f AND :t",
                [':f' => date('Y-m-d H:i:s', time() - ($delay + 48) * 3600), ':t' => date('Y-m-d H:i:s', time() - $delay * 3600)]) as $b) {
                if (!$notifications->hasSent((int) $b['id'], 'review_request')) {
                    $notifications->notifyReviewRequest($b);
                    $sent['review_whatsapp']++;
                }
            }
        });
    }

    echo 'Customer lifecycle run complete' . ($whatsappOn ? '' : ' (WhatsApp jobs skipped: Customer WhatsApp is off)') . '. Sent: '
        . implode(', ', array_map(static fn($k, $v) => "$k $v", array_keys($sent), $sent)) . "\n";
} finally {
    $db->query('SELECT RELEASE_LOCK(' . $db->quote($lockName) . ')');
}
