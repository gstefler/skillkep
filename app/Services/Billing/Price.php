<?php

namespace App\Services\Billing;

/** The net price of one participation, in whole forints. */
final readonly class Price
{
    public int $net;

    public function __construct(public int $list, public float $discountPercent, ?int $net = null)
    {
        $this->net = $net ?? self::discounted($list, $discountPercent);
    }

    /** The list price less the discount, rounded to whole forints. */
    public static function discounted(int $list, float $percent): int
    {
        // Whole hundredths of a percent, so the rounding is exact.
        return (int) round($list * (10000 - (int) round($percent * 100)) / 10000);
    }

    /** VAT is always calculated on a net total, the way it is on an invoice line. */
    public static function vat(int $net, int $percent): int
    {
        return (int) round($net * $percent / 100);
    }
}
