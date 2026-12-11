<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Membership;

/**
 * Order-level discount applied once to the enrollment subtotal (before TCA).
 */
final class EnrollmentTotalDiscount
{
    /**
     * @return array{
     *     base: float,
     *     discount: float,
     *     taxable: float,
     *     tax: float,
     *     total: float,
     *     rate: float,
     *     exempt: bool
     * }
     */
    public static function apply(
        float $subtotal,
        float $discountAmount = 0.0,
        ?Company $company = null,
        ?Membership $membership = null,
    ): array {
        $base = round(max(0.0, $subtotal), 2);
        $discount = round(max(0.0, $discountAmount), 2);
        if ($discount > $base) {
            $discount = $base;
        }

        $taxable = round(max(0.0, $base - $discount), 2);
        $split = TcaTax::split($taxable, $company, $membership);

        return [
            'base' => $base,
            'discount' => $discount,
            'taxable' => $taxable,
            'tax' => $split['tax'],
            'total' => $split['total'],
            'rate' => $split['rate'],
            'exempt' => $split['exempt'],
        ];
    }

    /**
     * Normalize a request discount field (blank → 0).
     */
    public static function normalize(?string $raw): float
    {
        if ($raw === null) {
            return 0.0;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return 0.0;
        }

        return round(max(0.0, (float) $trimmed), 2);
    }
}
