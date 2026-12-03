<?php

namespace App\Support;

// Prices in this system already include VAT, so VAT is the portion inside a total, never added on top of it.
class Vat
{
    public static function rate(): float
    {
        return (float) config('checkout.vat_rate', 0.12);
    }

    /** "12" for a 12% rate, for labels such as "VAT (12%)". */
    public static function percent(): string
    {
        return rtrim(rtrim(number_format(self::rate() * 100, 2, '.', ''), '0'), '.');
    }

    /** The VAT contained in a VAT-inclusive amount. */
    public static function includedIn(float $gross): float
    {
        return round($gross * self::rate() / (1 + self::rate()), 2);
    }
}
