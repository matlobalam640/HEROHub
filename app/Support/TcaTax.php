<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Membership;

class TcaTax
{
    public static function configuredRate(): float
    {
        return max(0.0, (float) config('usa_payments.tax_rate', 0.10));
    }

    public static function configuredPercentLabel(): string
    {
        return (string) (int) round(self::configuredRate() * 100);
    }

    /**
     * TCA rate for a checkout context. Exempt company or membership → 0%.
     */
    public static function rate(?Company $company = null, ?Membership $membership = null): float
    {
        if ($company?->tax_exempt) {
            return 0.0;
        }

        if ($membership?->tax_exempt) {
            return 0.0;
        }

        // Employee memberships under a tax-exempt company inherit exemption.
        if ($membership?->company_id) {
            $membership->loadMissing('company');
            if ($membership->company?->tax_exempt) {
                return 0.0;
            }
        }

        return self::configuredRate();
    }

    /**
     * @return array{base: float, tax: float, total: float, rate: float, exempt: bool}
     */
    public static function split(float $base, ?Company $company = null, ?Membership $membership = null): array
    {
        $base = round(max(0.0, $base), 2);
        $rate = self::rate($company, $membership);
        $tax = round($base * $rate, 2);

        return [
            'base' => $base,
            'tax' => $tax,
            'total' => round($base + $tax, 2),
            'rate' => $rate,
            'exempt' => $rate <= 0.0,
        ];
    }

    public static function taxLineLabel(?Company $company = null, ?Membership $membership = null): string
    {
        if (self::rate($company, $membership) <= 0.0) {
            return 'Tax exempt';
        }

        return 'TCA ('.self::configuredPercentLabel().'%)';
    }
}
