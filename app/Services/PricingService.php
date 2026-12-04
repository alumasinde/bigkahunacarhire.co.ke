<?php
declare(strict_types=1);

/**
 * One place that works out what a rental costs.
 *
 *   subtotal  = days × (daily rate [+ chauffeur fee])
 *   long-rental discount = a percentage of the car-hire part only
 *                          (chauffeur fees are wages and are never discounted)
 *   promo discount       = from a promo code, on what is left after that
 *   total     = subtotal − discounts (never below zero)
 *
 * The booking form shows the same numbers through window.bkPricing, but the
 * server always recalculates with this class before saving a booking.
 */
final class PricingService
{
    public static function make(): self
    {
        return new self();
    }

    /** Whole rental days, rounding part days up (same rule as the booking form). */
    public static function rentalDays(string $pickup, string $return): int
    {
        $seconds = strtotime($return) - strtotime($pickup);
        return max(1, (int) ceil($seconds / 86400));
    }

    /** The long-rental tiers, longest first. */
    public function longRentalTiers(): array
    {
        if (setting('pricing', 'long_rental_enabled', '0') !== '1') {
            return [];
        }
        $tiers = [];
        foreach ([['monthly', 'Monthly rate'], ['weekly', 'Weekly rate']] as [$key, $label]) {
            $minDays = (int) setting('pricing', $key . '_min_days', '0');
            $percent = (float) setting('pricing', $key . '_discount_percent', '0');
            if ($minDays >= 2 && $percent > 0 && $percent < 100) {
                $tiers[] = ['min_days' => $minDays, 'percent' => $percent, 'label' => $label . ' (' . rtrim(rtrim(number_format($percent, 2), '0'), '.') . '% off)'];
            }
        }
        usort($tiers, static fn(array $a, array $b): int => $b['min_days'] <=> $a['min_days']);
        return $tiers;
    }

    public function longRentalTierFor(int $days): ?array
    {
        foreach ($this->longRentalTiers() as $tier) {
            if ($days >= $tier['min_days']) {
                return $tier;
            }
        }
        return null;
    }

    /**
     * Full price breakdown. $promo is a validated promo_codes row (or null).
     *
     * @return array{days:int, car_subtotal:float, chauffeur_subtotal:float, subtotal:float,
     *               discount_amount:float, discount_label:?string, promo_discount:float,
     *               promo_code:?string, promo_code_id:?int, total:float}
     */
    public function quote(float $pricePerDay, float $chauffeurFeePerDay, int $days, bool $withDriver, ?array $promo = null): array
    {
        $days = max(1, $days);
        $carSubtotal = round($days * max(0.0, $pricePerDay), 2);
        $chauffeurSubtotal = $withDriver ? round($days * max(0.0, $chauffeurFeePerDay), 2) : 0.0;
        $subtotal = round($carSubtotal + $chauffeurSubtotal, 2);

        $discount = 0.0;
        $discountLabel = null;
        $tier = $this->longRentalTierFor($days);
        if ($tier !== null && $carSubtotal > 0) {
            $discount = round($carSubtotal * $tier['percent'] / 100, 2);
            $discountLabel = $tier['label'];
        }

        $promoDiscount = 0.0;
        if ($promo !== null) {
            $promoDiscount = PromoCodeService::make()->discountFor($promo, $subtotal - $discount);
        }

        return [
            'days' => $days,
            'car_subtotal' => $carSubtotal,
            'chauffeur_subtotal' => $chauffeurSubtotal,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'discount_label' => $discountLabel,
            'promo_discount' => $promoDiscount,
            'promo_code' => $promo['code'] ?? null,
            'promo_code_id' => isset($promo['id']) ? (int) $promo['id'] : null,
            'total' => max(0.0, round($subtotal - $discount - $promoDiscount, 2)),
        ];
    }

    /** Settings the booking page needs to show the same numbers instantly. */
    public function clientConfig(): array
    {
        return [
            'tiers' => array_map(static fn(array $t): array => [
                'minDays' => $t['min_days'], 'percent' => $t['percent'], 'label' => $t['label'],
            ], $this->longRentalTiers()),
            'promoEnabled' => setting('pricing', 'promo_codes_enabled', '0') === '1',
        ];
    }
}
