<?php
declare(strict_types=1);

/**
 * Partner cars: owners whose cars Big Kahuna rents out for a commission.
 *
 * How a partner's share is worked out (per completed booking):
 *   car hire   = booking total - chauffeur part (driver wages stay with Big Kahuna)
 *   collected  = what the customer actually paid towards the booking (capped at the total)
 *   shared     = collected x (car hire / total)
 *   commission = shared x Big Kahuna commission %
 *   partner    = shared - commission
 *
 * The partner, commission % and chauffeur part are saved on each booking when
 * it is made, so later changes to a car's deal never change past bookings.
 * A booking only becomes payable once it is completed AND fully paid by the
 * customer, and a payout marks the exact bookings it covers.
 */
final class PartnerService
{
    public const METHODS = ['mpesa' => 'M-Pesa', 'bank' => 'Bank transfer', 'cash' => 'Cash'];
    public const CYCLES = ['weekly' => 'Every week', 'biweekly' => 'Every two weeks', 'monthly' => 'Every month'];

    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    // ---------------------------------------------------------------- partners

    public function all(bool $activeOnly = false): array
    {
        $sql = "SELECT p.*,
                       (SELECT COUNT(*) FROM cars c WHERE c.partner_id = p.id AND c.status <> 'retired') AS cars_count
                FROM car_partners p"
            . ($activeOnly ? ' WHERE p.is_active = 1' : '')
            . ' ORDER BY p.is_active DESC, p.first_name, p.last_name';
        return $this->db->query($sql)->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM car_partners WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function fullName(array $p): string
    {
        return trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
    }

    /** @return array{0: array, 1: list<string>} */
    public function clean(array $in): array
    {
        $errors = [];
        $method = (string)($in['payout_method'] ?? 'mpesa');
        $data = [
            'first_name' => mb_substr(trim(strip_tags((string)($in['first_name'] ?? ''))), 0, 100),
            'last_name' => mb_substr(trim(strip_tags((string)($in['last_name'] ?? ''))), 0, 100),
            'phone' => mb_substr(trim((string)($in['phone'] ?? '')), 0, 30),
            'email' => strtolower(trim((string)($in['email'] ?? ''))),
            'payout_method' => isset(self::METHODS[$method]) ? $method : 'mpesa',
            'payout_details' => mb_substr(trim(strip_tags((string)($in['payout_details'] ?? ''))), 0, 255),
            'default_commission_pct' => trim((string)($in['default_commission_pct'] ?? '')),
            'notes' => mb_substr(trim(strip_tags((string)($in['notes'] ?? ''))), 0, 2000),
            'id_number' => mb_substr(trim(strip_tags((string)($in['id_number'] ?? ''))), 0, 30),
            'kra_pin' => strtoupper(preg_replace('/\s+/', '', (string)($in['kra_pin'] ?? '')) ?? ''),
            'address' => mb_substr(trim(strip_tags((string)($in['address'] ?? ''))), 0, 255),
            'agreement_start' => trim((string)($in['agreement_start'] ?? '')),
            'payout_cycle' => isset(self::CYCLES[(string)($in['payout_cycle'] ?? '')]) ? (string)$in['payout_cycle'] : 'monthly',
            'is_active' => !empty($in['is_active']) ? 1 : 0,
        ];
        if ($data['first_name'] === '' || $data['last_name'] === '') $errors[] = 'First name and last name are required.';
        if (strlen(preg_replace('/\D+/', '', $data['phone']) ?? '') < 9) $errors[] = 'Enter a valid phone number.';
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email or leave it empty.';
        if (!is_numeric($data['default_commission_pct']) || (float)$data['default_commission_pct'] < 0 || (float)$data['default_commission_pct'] > 100) {
            $errors[] = 'Commission must be a number from 0 to 100.';
        } else {
            $data['default_commission_pct'] = round((float)$data['default_commission_pct'], 2);
        }
        if ($data['kra_pin'] !== '' && !preg_match('/^[A-Z]\d{9}[A-Z]$/', $data['kra_pin'])) $errors[] = 'KRA PIN should look like A012345678B, or leave it empty.';
        if ($data['agreement_start'] !== '') {
            $dt = DateTime::createFromFormat('!Y-m-d', $data['agreement_start']);
            if (!$dt || $dt->format('Y-m-d') !== $data['agreement_start']) $errors[] = 'Enter a valid agreement start date or leave it empty.';
        }
        if ($data['payout_method'] === 'mpesa' && $data['payout_details'] === '') $data['payout_details'] = $data['phone'];
        return [$data, $errors];
    }

    public function save(array $d, ?int $id): int
    {
        $params = [
            ':f' => $d['first_name'], ':l' => $d['last_name'], ':p' => $d['phone'], ':e' => $d['email'] ?: null,
            ':m' => $d['payout_method'], ':pd' => $d['payout_details'] ?: null, ':c' => $d['default_commission_pct'],
            ':n' => $d['notes'] ?: null, ':a' => $d['is_active'],
            ':idn' => $d['id_number'] ?: null, ':kra' => $d['kra_pin'] ?: null, ':addr' => $d['address'] ?: null,
            ':ast' => $d['agreement_start'] ?: null, ':cy' => $d['payout_cycle'],
        ];
        if ($id) {
            $params[':id'] = $id;
            $this->db->prepare(
                'UPDATE car_partners SET first_name=:f, last_name=:l, phone=:p, email=:e, payout_method=:m, payout_details=:pd,
                    default_commission_pct=:c, notes=:n, is_active=:a, id_number=:idn, kra_pin=:kra, address=:addr,
                    agreement_start=:ast, payout_cycle=:cy WHERE id=:id'
            )->execute($params);
            return $id;
        }
        $this->db->prepare(
            'INSERT INTO car_partners (first_name, last_name, phone, email, payout_method, payout_details, default_commission_pct, notes, is_active,
                id_number, kra_pin, address, agreement_start, payout_cycle)
             VALUES (:f, :l, :p, :e, :m, :pd, :c, :n, :a, :idn, :kra, :addr, :ast, :cy)'
        )->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function carsFor(int $partnerId): array
    {
        $stmt = $this->db->prepare('SELECT id, name, plate_number, status, partner_commission_pct FROM cars WHERE partner_id = :p ORDER BY name');
        $stmt->execute([':p' => $partnerId]);
        return $stmt->fetchAll();
    }

    /** Cars for the agreement's vehicle schedule (active cars only, not retired). */
    public function agreementCars(int $partnerId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, name, brand, model, year, plate_number, partner_commission_pct FROM cars
             WHERE partner_id = :p AND status <> 'retired' ORDER BY name"
        );
        $stmt->execute([':p' => $partnerId]);
        return $stmt->fetchAll();
    }

    // -------------------------------------------------------------------- cars

    /**
     * Sets who owns a car. Bookings of this car that are not finished yet
     * (pending, confirmed, on hire) and not paid out follow the new owner;
     * completed bookings keep the owner and commission they had.
     */
    public function assignCar(int $carId, ?int $partnerId, ?float $commissionPct): void
    {
        if ($partnerId && !$this->find($partnerId)) $partnerId = null;
        $commissionPct = $partnerId && $commissionPct !== null ? round(max(0.0, min(100.0, $commissionPct)), 2) : null;

        $this->db->prepare('UPDATE cars SET partner_id = :p, partner_commission_pct = :c WHERE id = :id')
            ->execute([':p' => $partnerId, ':c' => $commissionPct, ':id' => $carId]);

        $this->db->prepare(
            "UPDATE bookings SET partner_id = :p, partner_commission_pct = :c
             WHERE car_id = :id AND status IN ('pending','confirmed','ongoing') AND partner_payout_id IS NULL"
        )->execute([':p' => $partnerId, ':c' => $commissionPct, ':id' => $carId]);
    }

    /** Called right after a booking is created: saves owner, commission and chauffeur part. */
    public function snapshotBooking(int $bookingId, ?float $chauffeurAmount): void
    {
        $this->db->prepare(
            'UPDATE bookings b JOIN cars c ON c.id = b.car_id
             LEFT JOIN car_partners p ON p.id = c.partner_id
             SET b.partner_id = c.partner_id,
                 b.partner_commission_pct = CASE WHEN c.partner_id IS NULL THEN NULL ELSE COALESCE(c.partner_commission_pct, p.default_commission_pct) END,
                 b.chauffeur_amount = :ch
             WHERE b.id = :id'
        )->execute([':ch' => $chauffeurAmount !== null ? round($chauffeurAmount, 2) : null, ':id' => $bookingId]);
    }

    // ---------------------------------------------------------------- earnings

    /** Raw rows for a partner (or all partners) with what the customer has paid. */
    private function bookingRows(string $where, array $params): array
    {
        $stmt = $this->db->prepare(
            "SELECT b.id, b.booking_ref, b.car_id, b.partner_id, b.partner_commission_pct, b.partner_payout_id,
                    b.first_name, b.last_name, b.pickup_date, b.return_date, b.actual_return_at, b.total_days,
                    b.driver_option, b.total_price, b.chauffeur_amount, b.status,
                    c.name AS car_name, c.plate_number, c.chauffeur_fee_per_day, c.location AS car_location,
                    c.partner_commission_pct AS car_commission_pct,
                    p.first_name AS partner_first_name, p.last_name AS partner_last_name, p.default_commission_pct,
                    (SELECT COALESCE(SUM(pm.amount), 0) FROM payments pm WHERE pm.booking_id = b.id AND pm.status = 'completed') AS paid
             FROM bookings b
             JOIN cars c ON c.id = b.car_id
             JOIN car_partners p ON p.id = b.partner_id
             WHERE {$where}
             ORDER BY COALESCE(b.actual_return_at, b.return_date), b.id"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Adds the money columns to one booking row. */
    public function line(array $b): array
    {
        $total = max(0.0, (float)$b['total_price']);
        $estimated = false;
        if ($b['chauffeur_amount'] !== null) {
            $chauffeur = (float)$b['chauffeur_amount'];
        } elseif ($b['driver_option'] === 'with_driver') {
            // Older or quoted bookings: estimate the driver part from today's rate.
            $fee = CarService::make()->effectiveChauffeurFee(['chauffeur_fee_per_day' => $b['chauffeur_fee_per_day'], 'location' => $b['car_location']]);
            $chauffeur = (int)$b['total_days'] * $fee;
            $estimated = $chauffeur > 0;
        } else {
            $chauffeur = 0.0;
        }
        $chauffeur = round(min($total, max(0.0, $chauffeur)), 2);
        $carHire = round($total - $chauffeur, 2);
        $collected = round(min($total, max(0.0, (float)$b['paid'])), 2);
        $shared = $total > 0 ? round($collected * $carHire / $total, 2) : 0.0;
        $pct = $b['partner_commission_pct'] ?? $b['car_commission_pct'] ?? $b['default_commission_pct'] ?? 0;
        $pct = (float)$pct;
        $commission = round($shared * $pct / 100, 2);

        return $b + [
            'chauffeur' => $chauffeur,
            'chauffeur_estimated' => $estimated,
            'car_hire' => $carHire,
            'collected' => $collected,
            'customer_owes' => round($total - $collected, 2),
            'shared' => $shared,
            'commission_pct' => $pct,
            'commission' => $commission,
            'partner_share' => round($shared - $commission, 2),
            'returned_on' => $b['actual_return_at'] ?: $b['return_date'],
        ];
    }

    /**
     * Completed, not yet paid-out bookings for a partner, split into
     * payable (customer paid in full) and waiting (customer still owes).
     * @return array{ready: list<array>, waiting: list<array>, total: float}
     */
    public function statement(int $partnerId, ?string $upTo = null): array
    {
        $params = [':p' => $partnerId];
        $where = "b.partner_id = :p AND b.status = 'completed' AND b.partner_payout_id IS NULL";
        if ($upTo) {
            $where .= ' AND DATE(COALESCE(b.actual_return_at, b.return_date)) <= :upto';
            $params[':upto'] = $upTo;
        }
        $ready = $waiting = [];
        foreach ($this->bookingRows($where, $params) as $row) {
            $line = $this->line($row);
            if ($line['customer_owes'] > 0.009) $waiting[] = $line; else $ready[] = $line;
        }
        return ['ready' => $ready, 'waiting' => $waiting, 'total' => round(array_sum(array_column($ready, 'partner_share')), 2)];
    }

    /** Bookings currently on hire / upcoming for a partner (no money owed yet). */
    public function upcoming(int $partnerId): array
    {
        $stmt = $this->db->prepare(
            "SELECT b.booking_ref, b.pickup_date, b.return_date, b.status, b.total_price, c.name AS car_name
             FROM bookings b JOIN cars c ON c.id = b.car_id
             WHERE b.partner_id = :p AND b.status IN ('pending','confirmed','ongoing')
             ORDER BY b.pickup_date LIMIT 50"
        );
        $stmt->execute([':p' => $partnerId]);
        return $stmt->fetchAll();
    }

    /** All partners' completed bookings returned in a date range (for the report). */
    public function report(string $from, string $to, ?int $partnerId = null): array
    {
        $where = "b.status = 'completed' AND DATE(COALESCE(b.actual_return_at, b.return_date)) BETWEEN :from AND :to";
        $params = [':from' => $from, ':to' => $to];
        if ($partnerId) {
            $where .= ' AND b.partner_id = :p';
            $params[':p'] = $partnerId;
        }
        return array_map([$this, 'line'], $this->bookingRows($where, $params));
    }

    /** Unpaid (ready) totals per partner for the Partners list. @return array<int,float> */
    public function readyTotals(): array
    {
        $totals = [];
        $rows = $this->bookingRows("b.status = 'completed' AND b.partner_payout_id IS NULL", []);
        foreach ($rows as $row) {
            $line = $this->line($row);
            if ($line['customer_owes'] > 0.009) continue;
            $totals[(int)$line['partner_id']] = round(($totals[(int)$line['partner_id']] ?? 0) + $line['partner_share'], 2);
        }
        return $totals;
    }

    // ----------------------------------------------------------------- payouts

    /**
     * Records a payout for the chosen bookings. Amounts are recalculated here
     * (never taken from the form). Fails if any booking is not payable, so a
     * booking can never be paid twice.
     */
    public function recordPayout(int $partnerId, array $bookingIds, string $method, string $reference, string $paidAt, ?string $notes, ?int $userId): array
    {
        $bookingIds = array_values(array_unique(array_filter(array_map('intval', $bookingIds))));
        if (!$bookingIds) throw new RuntimeException('Choose at least one booking to pay out.');
        $method = isset(self::METHODS[$method]) ? $method : 'mpesa';
        $paidAtTs = strtotime($paidAt) ?: time();

        $this->db->beginTransaction();
        try {
            $statement = $this->statement($partnerId);
            $ready = [];
            foreach ($statement['ready'] as $line) $ready[(int)$line['id']] = $line;
            $chosen = [];
            foreach ($bookingIds as $id) {
                if (!isset($ready[$id])) throw new RuntimeException('One of the chosen bookings is no longer payable (already paid out, not completed or not fully paid). Refresh and try again.');
                $chosen[] = $ready[$id];
            }
            $amount = round(array_sum(array_column($chosen, 'partner_share')), 2);
            if ($amount <= 0) throw new RuntimeException('Nothing to pay for the chosen bookings.');

            $this->db->prepare(
                'INSERT INTO partner_payouts (partner_id, amount, bookings_count, method, reference, notes, paid_at, created_by)
                 VALUES (:p, :a, :n, :m, :r, :notes, :at, :u)'
            )->execute([
                ':p' => $partnerId, ':a' => $amount, ':n' => count($chosen), ':m' => $method,
                ':r' => mb_substr(trim($reference), 0, 60) ?: null, ':notes' => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 255) : null,
                ':at' => date('Y-m-d H:i:s', $paidAtTs), ':u' => $userId,
            ]);
            $payoutId = (int)$this->db->lastInsertId();

            $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
            $upd = $this->db->prepare("UPDATE bookings SET partner_payout_id = ? WHERE partner_payout_id IS NULL AND partner_id = ? AND id IN ($placeholders)");
            $upd->execute(array_merge([$payoutId, $partnerId], $bookingIds));
            if ($upd->rowCount() !== count($bookingIds)) throw new RuntimeException('Some bookings were paid out at the same time by someone else. Nothing was saved; refresh and try again.');

            $this->db->commit();
            return ['id' => $payoutId, 'amount' => $amount, 'count' => count($chosen)];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function payouts(int $partnerId): array
    {
        $stmt = $this->db->prepare(
            "SELECT po.*, CONCAT(u.first_name, ' ', u.last_name) AS recorded_by
             FROM partner_payouts po LEFT JOIN users u ON u.id = po.created_by
             WHERE po.partner_id = :p ORDER BY po.paid_at DESC, po.id DESC"
        );
        $stmt->execute([':p' => $partnerId]);
        return $stmt->fetchAll();
    }

    public function payout(int $payoutId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM partner_payouts WHERE id = :id');
        $stmt->execute([':id' => $payoutId]);
        return $stmt->fetch() ?: null;
    }

    /** The booking lines a payout covered (recomputed for display). */
    public function payoutLines(int $payoutId): array
    {
        return array_map([$this, 'line'], $this->bookingRows('b.partner_payout_id = :po', [':po' => $payoutId]));
    }

    // -------------------------------------------------------------------- CSV

    /** Spreadsheet-safe cell: stops Excel treating text like "=..." as a formula. */
    public static function csvCell(mixed $v): string
    {
        $v = (string)$v;
        return ($v !== '' && strpbrk($v[0], '=+-@') !== false && !is_numeric($v)) ? "'" . $v : $v;
    }
}
