<?php
declare(strict_types=1);

final class PaymentService
{
    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    public function create(int $bookingId, string $phone, float $amount, string $method = 'stk', ?string $manualRecipient = null, string $purpose = 'deposit', ?string $gateway = null): int
    {
        $method = in_array($method, ['stk', 'manual'], true) ? $method : 'stk';
        $purpose = in_array($purpose, ['deposit', 'balance', 'other'], true) ? $purpose : 'other';
        $gateway = in_array($gateway, ['daraja', 'payhero'], true) ? $gateway : null;
        $stmt = $this->db->prepare(
            'INSERT INTO payments (booking_id, payment_method, gateway, payment_purpose, phone, amount, manual_recipient, status)
             VALUES (:booking_id, :method, :gateway, :purpose, :phone, :amount, :manual_recipient, "pending")'
        );
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':method' => $method,
            ':gateway' => $gateway,
            ':phone' => $phone,
            ':amount' => $amount,
            ':manual_recipient' => $manualRecipient,
            ':purpose' => $purpose,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function latestPendingManualForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id AND payment_method = 'manual' AND status = 'pending'
             ORDER BY created_at DESC LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function submitManualReceipt(int $paymentId, string $receipt): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments
             SET mpesa_receipt_number = :receipt, result_code = 'MANUAL_PENDING',
                 result_desc = 'Manual M-Pesa transaction submitted for verification'
             WHERE id = :id AND payment_method = 'manual' AND status = 'pending'"
        );
        return $stmt->execute([':receipt' => $receipt, ':id' => $paymentId]);
    }

    public function verifyManual(int $paymentId, int $adminUserId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments
             SET status = 'completed', result_code = '0',
                 result_desc = 'Manual M-Pesa payment verified by staff',
                 manual_verified_by = :admin_id, manual_verified_at = NOW()
             WHERE id = :id AND payment_method = 'manual' AND status = 'pending'
               AND mpesa_receipt_number IS NOT NULL AND mpesa_receipt_number <> ''"
        );
        return $stmt->execute([':admin_id' => $adminUserId, ':id' => $paymentId]);
    }

    public function rejectManual(int $paymentId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments
             SET status = 'failed', result_code = 'MANUAL_REJECTED',
                 result_desc = 'Manual M-Pesa payment rejected by staff'
             WHERE id = :id AND payment_method = 'manual' AND status = 'pending'"
        );
        return $stmt->execute([':id' => $paymentId]);
    }

    public function attachCheckoutIds(int $paymentId, string $checkoutRequestId, string $merchantRequestId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE payments SET checkout_request_id = :cid, merchant_request_id = :mid WHERE id = :id'
        );
        return $stmt->execute([':cid' => $checkoutRequestId, ':mid' => $merchantRequestId, ':id' => $paymentId]);
    }

    public function findByCheckoutId(string $checkoutRequestId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM payments WHERE checkout_request_id = :cid LIMIT 1');
        $stmt->execute([':cid' => $checkoutRequestId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM payments WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Returns the payment that should represent the booking in customer/admin UI.
     * A completed payment always wins over a newer pending/failed attempt so an
     * abandoned second checkout cannot make a successfully paid booking look unpaid.
     */
    public function latestForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id
             ORDER BY
               CASE status WHEN 'completed' THEN 0 WHEN 'pending' THEN 1 WHEN 'failed' THEN 2 ELSE 3 END,
               created_at DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function completedTotalForBooking(int $bookingId): float
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0)
             FROM payments
             WHERE booking_id = :booking_id
               AND status = 'completed'"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        return (float)$stmt->fetchColumn();
    }

    public function latestCompletedForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id AND status = 'completed'
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function completedPaymentsForBooking(int $bookingId): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id AND status = 'completed'
             ORDER BY created_at ASC, id ASC"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        return $stmt->fetchAll();
    }

    /**
     * The newest Kopo Kopo STK prompt for a booking that is still waiting for
     * the customer's PIN. Used to stop double prompts.
     */
    public function latestPendingKopoKopoForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id
               AND gateway = 'kopokopo'
               AND status = 'pending'
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * The newest Daraja STK prompt for a booking that is still waiting for
     * the customer's PIN. Used to stop double prompts, mirroring
     * latestPendingKopoKopoForBooking(). Also matches rows falsely failed by
     * an interim "still processing" stkquery answer so a retry resumes the
     * same prompt instead of charging the customer twice.
     */
    public function latestPendingDarajaForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id
               AND payment_method = 'stk'
               AND (gateway IS NULL OR gateway = '' OR gateway = 'daraja')
               AND (status = 'pending'
                    OR (status = 'failed' AND checkout_request_id IS NOT NULL
                        AND result_desc REGEXP 'still|processing|pending'))
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * The newest Pay Hero prompt for a booking that is still waiting for
     * the customer's PIN. Pay Hero's FAILED answer is definitive (no
     * interim states like Daraja's), so only pending rows dedupe.
     */
    public function latestPendingPayHeroForBooking(int $bookingId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE booking_id = :booking_id
               AND payment_method = 'stk'
               AND gateway = 'payhero'
               AND status = 'pending'
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->execute([':booking_id' => $bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Fill in the M-Pesa receipt on a payment already completed without one
     * (Daraja's stkquery confirms the payment but carries no receipt; the
     * slower callback brings it later). Never touches a payment that already
     * has a receipt.
     */
    public function backfillReceipt(int $paymentId, string $receipt): bool
    {
        if ($receipt === '') {
            return false;
        }
        $stmt = $this->db->prepare(
            "UPDATE payments SET mpesa_receipt_number = :receipt
             WHERE id = :id AND status = 'completed'
               AND (mpesa_receipt_number IS NULL OR mpesa_receipt_number = '')"
        );
        return $stmt->execute([':receipt' => mb_substr($receipt, 0, 30), ':id' => $paymentId]);
    }

    /**
     * A Daraja prompt whose send response was lost: the row stayed pending
     * with no checkout_request_id, so the callback cannot find it by id.
     * Matches by phone + amount within the last $minutes so the money can
     * still be attached to the right booking.
     */
    public function findOrphanedDarajaSend(string $phone, float $amount, int $minutes = 15): ?array
    {
        // Also matches rows falsely marked NOT_SENT: a successful send whose
        // answer was misread leaves a failed row the callback should revive.
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE payment_method = 'stk'
               AND (gateway IS NULL OR gateway = '' OR gateway = 'daraja')
               AND (status = 'pending' OR (status = 'failed' AND result_code = 'NOT_SENT'))
               AND checkout_request_id IS NULL
               AND phone = :phone
               AND ABS(amount - :amount) < 0.01
               AND created_at > (NOW() - INTERVAL :minutes MINUTE)
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->bindValue(':phone', $phone);
        $stmt->bindValue(':amount', $amount);
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Exactly one untracked Daraja send in the last $minutes, or null. Used
     * for failure callbacks, which carry no phone/amount metadata to match on.
     */
    public function findSingleRecentOrphanedDaraja(int $minutes = 10): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE payment_method = 'stk'
               AND (gateway IS NULL OR gateway = '' OR gateway = 'daraja')
               AND (status = 'pending' OR (status = 'failed' AND result_code = 'NOT_SENT'))
               AND checkout_request_id IS NULL
               AND created_at > (NOW() - INTERVAL :minutes MINUTE)
             ORDER BY created_at DESC, id DESC LIMIT 2"
        );
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Put a falsely-failed send back to pending so a callback can complete
     * it. Only rows marked NOT_SENT are eligible.
     */
    public function reopenOrphanedSend(int $paymentId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET status = 'pending', result_code = NULL, result_desc = NULL
             WHERE id = :id AND status = 'failed' AND result_code = 'NOT_SENT'"
        );
        return $stmt->execute([':id' => $paymentId]);
    }

    /** Pending Kopo Kopo prompts older than $minutes (for reconciliation). */
    public function stalePendingKopoKopo(int $minutes = 3, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE gateway = 'kopokopo' AND status = 'pending'
               AND checkout_request_id IS NOT NULL
               AND created_at < (NOW() - INTERVAL :minutes MINUTE)
             ORDER BY created_at ASC LIMIT :lim"
        );
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Record an M-Pesa STK Push sent through Kopo Kopo. */
    public function createKopoKopo(
        int $bookingId,
        string $phone,
        ?string $email,
        float $amount,
        string $reference,
        string $purpose = 'deposit'
    ): int {
        if (!in_array($purpose, ['deposit', 'balance', 'other'], true)) {
            $purpose = 'other';
        }

        $stmt = $this->db->prepare(
            "INSERT INTO payments
             (booking_id, payment_method, gateway, channel, reference, payment_purpose, phone, customer_email, amount, status)
             VALUES (:booking_id, 'stk', 'kopokopo', 'mpesa', :reference, :purpose, :phone, :email, :amount, 'pending')"
        );
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':reference' => $reference,
            ':purpose' => $purpose,
            ':phone' => $phone,
            ':email' => $email !== '' ? $email : null,
            ':amount' => $amount,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Store Kopo Kopo's incoming-payment id; status checks and callbacks use it. */
    public function attachKopoKopoId(int $paymentId, string $k2Id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE payments SET checkout_request_id = :cid, gateway_transaction_id = :tid WHERE id = :id'
        );
        return $stmt->execute([':cid' => $k2Id, ':tid' => $k2Id, ':id' => $paymentId]);
    }

    /** Mark a payment whose prompt could not be sent at all. */
    public function markRequestFailed(int $paymentId, string $message): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET status = 'failed', result_code = 'NOT_SENT', result_desc = :desc
             WHERE id = :id AND status = 'pending'"
        );
        return $stmt->execute([':desc' => mb_substr($message, 0, 255), ':id' => $paymentId]);
    }

    /** Bump updated_at so status polling can throttle calls to Kopo Kopo. */
    public function touch(int $paymentId): void
    {
        $this->db->prepare('UPDATE payments SET updated_at = NOW() WHERE id = :id')->execute([':id' => $paymentId]);
    }

    public function findByReference(string $reference): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM payments WHERE reference = :reference LIMIT 1'
        );
        $stmt->execute([':reference' => $reference]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function pendingManualVerificationCount(): int
    {
        return (int)$this->db->query(
            "SELECT COUNT(*) FROM payments
             WHERE payment_method = 'manual'
               AND status = 'pending'
               AND mpesa_receipt_number IS NOT NULL
               AND mpesa_receipt_number <> ''"
        )->fetchColumn();
    }

    /**
     * Completed-payment totals and counts by gateway for a date range,
     * so the dashboard/reports can show the payment-method mix
     * instead of only a combined total.
     *
     * @return array<string, array{label:string, count:int, total:float}>
     */
    public function completedTotalsByGateway(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                CASE
                    WHEN gateway = 'kopokopo' THEN 'kopokopo'
                    WHEN gateway = 'payhero' THEN 'payhero'
                    WHEN gateway = 'paystack' THEN 'paystack'
                    WHEN payment_method = 'manual' THEN 'manual'
                    ELSE 'stk'
                END AS bucket,
                COUNT(*) AS cnt,
                COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE status = 'completed'
               AND DATE(created_at) BETWEEN :from AND :to
             GROUP BY bucket"
        );
        $stmt->execute([':from' => $from, ':to' => $to]);

        $labels = ['kopokopo' => 'M-Pesa (Kopo Kopo)', 'payhero' => 'M-Pesa (Pay Hero)', 'stk' => 'M-Pesa STK (Daraja)', 'manual' => 'Manual M-Pesa'];
        $result = [];
        foreach ($labels as $key => $label) {
            $result[$key] = ['label' => $label, 'count' => 0, 'total' => 0.0];
        }
        foreach ($stmt->fetchAll() as $row) {
            $bucket = (string)$row['bucket'];
            // Old Paystack payments only appear when the range contains some.
            $result[$bucket] ??= ['label' => 'Paystack (old)', 'count' => 0, 'total' => 0.0];
            $result[$bucket]['count'] = (int)$row['cnt'];
            $result[$bucket]['total'] = (float)$row['total'];
        }
        return $result;
    }

    /**
     * Payments list for the admin Payments screen — every payment attempt
     * (not just the one representing a booking), joined with booking/customer
     * info, with filters for gateway, status, and free-text search.
     *
     * Gateway filter values: 'kopokopo', 'stk', 'manual', 'paystack' (old), '' (all).
     * A payment counts as 'stk' when it has no gateway and isn't manual —
     * this mirrors the bucket logic in completedTotalsByGateway().
     */
    public function searchAdmin(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'completed', 'failed', 'cancelled'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['gateway'])) {
            if ($filters['gateway'] === 'kopokopo') {
                $where[] = "p.gateway = 'kopokopo'";
            } elseif ($filters['gateway'] === 'payhero') {
                $where[] = "p.gateway = 'payhero'";
            } elseif ($filters['gateway'] === 'paystack') {
                $where[] = "p.gateway = 'paystack'";
            } elseif ($filters['gateway'] === 'manual') {
                $where[] = "p.payment_method = 'manual'";
            } elseif ($filters['gateway'] === 'stk') {
                $where[] = "(p.gateway IS NULL OR p.gateway IN ('', 'daraja')) AND p.payment_method != 'manual'";
            }
        }

        if (!empty($filters['needs_verification'])) {
            $where[] = "p.payment_method = 'manual' AND p.status = 'pending' AND p.mpesa_receipt_number IS NOT NULL AND p.mpesa_receipt_number <> ''";
        }

        if (!empty($filters['from'])) {
            $where[] = 'p.created_at >= :from_date';
            $params[':from_date'] = $filters['from'] . ' 00:00:00';
        }

        if (!empty($filters['to'])) {
            $where[] = 'p.created_at <= :to_date';
            $params[':to_date'] = $filters['to'] . ' 23:59:59';
        }

        if (!empty($filters['q'])) {
            $where[] = '(b.booking_ref LIKE :q1 OR b.first_name LIKE :q2 OR b.last_name LIKE :q3 '
                . 'OR p.phone LIKE :q4 OR p.reference LIKE :q5 OR p.mpesa_receipt_number LIKE :q6 '
                . 'OR p.gateway_transaction_id LIKE :q7)';
            $needle = '%' . trim($filters['q']) . '%';
            for ($i = 1; $i <= 7; $i++) {
                $params[':q' . $i] = $needle;
            }
        }

        $sql = "SELECT p.*, b.booking_ref, b.car_id, CONCAT(b.first_name, ' ', b.last_name) AS full_name,
                       b.status AS booking_status, c.name AS car_name
                FROM payments p
                JOIN bookings b ON b.id = p.booking_id
                JOIN cars c ON c.id = b.car_id";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY p.created_at DESC LIMIT 300';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function forBookings(array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT * FROM payments WHERE booking_id IN ($placeholders)
             ORDER BY
               CASE status WHEN 'completed' THEN 0 WHEN 'pending' THEN 1 WHEN 'failed' THEN 2 ELSE 3 END,
               created_at DESC, id DESC"
        );
        $stmt->execute(array_values($bookingIds));

        $byBooking = [];
        foreach ($stmt->fetchAll() as $row) {
            $byBooking[$row['booking_id']] ??= $row;
        }
        return $byBooking;
    }

    public function markCompleted(
        string $checkoutRequestId,
        string $receiptNumber,
        string $resultDesc,
        string $rawPayload
    ): bool {
        $stmt = $this->db->prepare(
            'UPDATE payments SET status = "completed", mpesa_receipt_number = :receipt,
                result_code = "0", result_desc = :desc, raw_callback = :raw
             WHERE checkout_request_id = :cid AND status IN ("pending", "failed")'
        );
        $stmt->execute([
            ':receipt' => mb_substr($receiptNumber, 0, 30),
            ':desc'    => mb_substr($resultDesc, 0, 255),
            ':raw'     => $rawPayload,
            ':cid'     => $checkoutRequestId,
        ]);
        // True only for the request that moved it to completed, so a
        // repeated callback never sends the receipt twice. 'failed' rows are
        // allowed back in: a definitive success (validated callback receipt
        // or stkquery ResultCode 0) is ground truth and can only arrive here
        // when an earlier check misread the prompt as dead.
        return $stmt->rowCount() > 0;
    }

    public function markFailed(string $checkoutRequestId, string $resultCode, string $resultDesc, string $rawPayload): bool
    {
        // Also allowed to overwrite a row that only holds an interim "still
        // processing" answer: when the real ending (cancelled, timeout, wrong
        // PIN) finally arrives it must replace the interim record.
        $stmt = $this->db->prepare(
            'UPDATE payments SET status = "failed", result_code = :code, result_desc = :desc, raw_callback = :raw
             WHERE checkout_request_id = :cid
               AND (status = "pending"
                    OR (status = "failed" AND result_desc REGEXP "still|processing|pending"))'
        );
        $stmt->execute([
            ':code' => mb_substr($resultCode, 0, 10),
            ':desc' => mb_substr($resultDesc, 0, 255),
            ':raw'  => $rawPayload,
            ':cid'  => $checkoutRequestId,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Apply a Daraja stkquery answer to a payment row. Returns true only
     * when the row moved to completed so callers run afterCompleted()
     * exactly once. Shared by the status poller, the admin recheck and
     * bin/reconcile-stk.php.
     */
    public function applyDarajaQueryResult(array $payment, array $result): bool
    {
        $checkoutId = (string)($payment['checkout_request_id'] ?? '');
        if ($checkoutId === '') {
            return false;
        }
        if ($result['state'] === 'completed') {
            return $this->markCompleted($checkoutId, '', $result['result_desc'] ?: 'M-Pesa payment received', $result['raw']);
        }
        if ($result['state'] === 'failed') {
            $this->markFailed($checkoutId, $result['result_code'] !== '' ? $result['result_code'] : 'QUERY', $result['result_desc'] ?: 'The M-Pesa prompt was not completed.', $result['raw']);
        }
        return false;
    }

    /**
     * Apply a Pay Hero transaction-status answer to a payment row. Unlike
     * Daraja's stkquery, a SUCCESS answer carries the M-Pesa receipt, so
     * completed rows get their receipt immediately. Returns true only when
     * the row moved to completed so callers run afterCompleted() once.
     */
    public function applyPayHeroQueryResult(array $payment, array $result): bool
    {
        $checkoutId = (string)($payment['checkout_request_id'] ?? '');
        if ($checkoutId === '') {
            return false;
        }
        if ($result['state'] === 'completed') {
            // Guard the amount: Pay Hero reports what was actually billed,
            // so a mismatched SUCCESS must not confirm the booking.
            $paid = (float)($result['amount'] ?? 0);
            if ($paid > 0 && abs($paid - (float)$payment['amount']) > 0.009) {
                error_log('[PAYHERO] payment ' . (int)$payment['id'] . ' not accepted: paid ' . $paid . ' but ' . $payment['amount'] . ' was requested.');
                $this->markFailed($checkoutId, 'AMOUNT', 'Paid ' . $paid . ' but ' . $payment['amount'] . ' was requested.', $result['raw']);
                return false;
            }
            return $this->markCompleted($checkoutId, (string)($result['receipt'] ?? ''), $result['result_desc'] ?: 'M-Pesa payment received', $result['raw']);
        }
        if ($result['state'] === 'failed') {
            $this->markFailed($checkoutId, $result['result_code'] !== '' ? $result['result_code'] : 'QUERY', $result['result_desc'] ?: 'The M-Pesa prompt was not completed.', $result['raw']);
        }
        return false;
    }

    /**
     * Pay Hero prompts still waiting for an ending, swept by
     * bin/reconcile-stk.php alongside the Daraja ones.
     */
    public function reconcilablePayHero(int $minutes = 120, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE payment_method = 'stk'
               AND gateway = 'payhero'
               AND checkout_request_id IS NOT NULL
               AND status = 'pending'
               AND created_at > (NOW() - INTERVAL :minutes MINUTE)
             ORDER BY created_at ASC LIMIT :lim"
        );
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Side effects of a payment reaching 'completed': confirm a pending
     * booking and send the customer/admin notifications. Shared by the
     * callback, the status poller, the admin recheck and the reconcile
     * sweep so every path confirms a payment the same way.
     */
    public function afterCompleted(int $paymentId): void
    {
        $completedPayment = $this->findById($paymentId);
        if (!$completedPayment) {
            return;
        }
        $bookingService = BookingService::make();
        $booking = $bookingService->find((int)$completedPayment['booking_id']);
        // A deposit confirms a pending booking. A balance paid at handover
        // never moves a booking backwards.
        if ($booking && $booking['status'] === 'pending') {
            $bookingService->updateStatus((int)$booking['id'], 'confirmed');
            $booking = $bookingService->find((int)$booking['id']) ?: $booking;
        }
        if ($booking) {
            NotificationService::make()->notifyPaymentReceived($booking, $completedPayment);
            NotificationService::make()->notifyAdminPaymentReceived($booking, $completedPayment);
        }
    }

    /**
     * Daraja prompts that still need a real ending: open pending ones and
     * rows falsely failed by an interim "still processing" answer. Swept
     * by bin/reconcile-stk.php so stuck rows heal even when nobody polls.
     */
    public function reconcilableDaraja(int $minutes = 120, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments
             WHERE payment_method = 'stk'
               AND (gateway IS NULL OR gateway = '' OR gateway = 'daraja')
               AND checkout_request_id IS NOT NULL
               AND (status = 'pending'
                    OR (status = 'failed' AND result_desc REGEXP 'still|processing|pending'))
               AND created_at > (NOW() - INTERVAL :minutes MINUTE)
             ORDER BY created_at ASC LIMIT :lim"
        );
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * A pending STK prompt older than $minutes is dead: M-Pesa prompts
     * live about a minute and the gateway would have given a real ending
     * by then, so no payment can still complete it. Failing it honestly
     * stops endless re-queries and lets the customer safely try again.
     * Covers Daraja and Pay Hero rows (same prompt lifetime on the phone).
     */
    public function expireStaleDarajaPending(int $minutes = 20): int
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET status = 'failed', result_code = 'EXPIRED',
                result_desc = 'The M-Pesa prompt expired before the payment was confirmed.'
             WHERE payment_method = 'stk'
               AND (gateway IS NULL OR gateway = '' OR gateway = 'daraja' OR gateway = 'payhero')
               AND status = 'pending'
               AND checkout_request_id IS NOT NULL
               AND created_at < (NOW() - INTERVAL :minutes MINUTE)"
        );
        $stmt->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }
}
