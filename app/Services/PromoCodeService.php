<?php
declare(strict_types=1);

/**
 * Promo codes: admin-managed discounts customers type on the booking form.
 *
 * A code is usable when it is active, inside its start/expiry window, under
 * its usage limit and the rental is long enough. Codes are stored in upper
 * case and matched case-insensitively. Usage is counted inside the booking
 * transaction (row lock) so a limited code cannot be over-used by two
 * customers booking at the same moment.
 */
final class PromoCodeService
{
    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9_-]/', '', $code));
    }

    public function enabled(): bool
    {
        return setting('pricing', 'promo_codes_enabled', '0') === '1';
    }

    /**
     * Returns [row, null] when the code can be used for a rental of $days,
     * or [null, customer-facing reason] when it cannot.
     */
    public function validate(string $code, int $days): array
    {
        $code = self::normalize($code);
        if ($code === '') return [null, 'Enter a promo code.'];
        if (!$this->enabled()) return [null, 'Promo codes are not available right now.'];

        $stmt = $this->db->prepare('SELECT * FROM promo_codes WHERE code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch();
        return $this->check($row ?: null, $days);
    }

    private function check(?array $row, int $days): array
    {
        if (!$row || (int) $row['is_active'] !== 1) return [null, 'That promo code is not valid.'];
        $now = time();
        if (!empty($row['starts_at']) && strtotime($row['starts_at']) > $now) return [null, 'That promo code is not active yet.'];
        if (!empty($row['expires_at']) && strtotime($row['expires_at']) < $now) return [null, 'That promo code has expired.'];
        if ($row['max_uses'] !== null && (int) $row['used_count'] >= (int) $row['max_uses']) return [null, 'That promo code has been fully used.'];
        if ($days < (int) $row['min_days']) {
            return [null, 'That promo code needs a rental of at least ' . (int) $row['min_days'] . ' days.'];
        }
        return [$row, null];
    }

    /** Discount this code gives on $base (never more than $base). */
    public function discountFor(array $promo, float $base): float
    {
        $base = max(0.0, $base);
        $value = (float) $promo['discount_value'];
        $discount = $promo['discount_type'] === 'fixed' ? $value : $base * $value / 100;
        if ($promo['max_discount'] !== null && (float) $promo['max_discount'] > 0) {
            $discount = min($discount, (float) $promo['max_discount']);
        }
        return round(min($discount, $base), 2);
    }

    /**
     * Counts one use. Must run inside the caller's transaction; locks the row
     * and re-checks the limits so concurrent bookings cannot exceed max_uses.
     */
    public function consume(PDO $db, int $promoId, int $days): void
    {
        $stmt = $db->prepare('SELECT * FROM promo_codes WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $promoId]);
        [$row, $error] = $this->check($stmt->fetch() ?: null, $days);
        if ($row === null) {
            throw new RuntimeException('Promo code: ' . $error . ' Remove it and try again.');
        }
        $db->prepare('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = :id')->execute([':id' => $promoId]);
    }

    /** Short public description, e.g. "10% off" or "KES 2,000 off". */
    public static function describe(array $promo): string
    {
        $text = $promo['discount_type'] === 'fixed'
            ? money((float) $promo['discount_value']) . ' off'
            : rtrim(rtrim(number_format((float) $promo['discount_value'], 2), '0'), '.') . '% off';
        if ($promo['discount_type'] === 'percent' && $promo['max_discount'] !== null && (float) $promo['max_discount'] > 0) {
            $text .= ' (up to ' . money((float) $promo['max_discount']) . ')';
        }
        return $text;
    }

    // ----- Admin -----------------------------------------------------------

    public function all(): array
    {
        return $this->db->query('SELECT * FROM promo_codes ORDER BY is_active DESC, created_at DESC')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM promo_codes WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Validates admin input; returns [cleanData, errors]. */
    public function clean(array $input, ?int $id = null): array
    {
        $errors = [];
        $data = [
            'code' => self::normalize((string) ($input['code'] ?? '')),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'discount_type' => ($input['discount_type'] ?? '') === 'fixed' ? 'fixed' : 'percent',
            'discount_value' => (float) ($input['discount_value'] ?? 0),
            'min_days' => max(1, (int) ($input['min_days'] ?? 1)),
            'max_discount' => ($input['max_discount'] ?? '') === '' ? null : (float) $input['max_discount'],
            'max_uses' => ($input['max_uses'] ?? '') === '' ? null : max(1, (int) $input['max_uses']),
            'starts_at' => $this->dateOrNull($input['starts_at'] ?? ''),
            'expires_at' => $this->dateOrNull($input['expires_at'] ?? ''),
            'is_active' => !empty($input['is_active']) ? 1 : 0,
        ];
        if (strlen($data['code']) < 3 || strlen($data['code']) > 40) {
            $errors[] = 'The code must be 3–40 letters, numbers, dashes or underscores.';
        }
        if ($data['discount_value'] <= 0) $errors[] = 'Enter a discount value above zero.';
        if ($data['discount_type'] === 'percent' && $data['discount_value'] > 90) $errors[] = 'A percentage discount cannot be more than 90%.';
        if ($data['starts_at'] && $data['expires_at'] && strtotime($data['expires_at']) <= strtotime($data['starts_at'])) {
            $errors[] = 'The expiry date must be after the start date.';
        }
        $dupe = $this->db->prepare('SELECT id FROM promo_codes WHERE code = :code AND id <> :id');
        $dupe->execute([':code' => $data['code'], ':id' => (int) $id]);
        if ($dupe->fetchColumn()) $errors[] = 'Another promo code already uses ' . $data['code'] . '.';
        return [$data, $errors];
    }

    public function save(array $data, ?int $id = null): int
    {
        $fields = ['code', 'description', 'discount_type', 'discount_value', 'min_days', 'max_discount', 'max_uses', 'starts_at', 'expires_at', 'is_active'];
        $params = [];
        foreach ($fields as $f) $params[':' . $f] = $data[$f];
        if ($id) {
            $set = implode(', ', array_map(static fn($f) => "$f = :$f", $fields));
            $params[':id'] = $id;
            $this->db->prepare("UPDATE promo_codes SET $set WHERE id = :id")->execute($params);
            return $id;
        }
        $this->db->prepare('INSERT INTO promo_codes (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')')->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): void
    {
        // Bookings keep the code text, so deleting a code never changes a booking.
        $this->db->prepare('UPDATE bookings SET promo_code_id = NULL WHERE promo_code_id = :id')->execute([':id' => $id]);
        $this->db->prepare('DELETE FROM promo_codes WHERE id = :id')->execute([':id' => $id]);
    }

    private function dateOrNull(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') return null;
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }
}
