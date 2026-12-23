<?php

namespace App\Services\Billing;

use App\Models\BillingItem;
use App\Models\Course;
use App\Models\Distributor;
use Illuminate\Support\Facades\DB;

/**
 * The current price list: course list prices and distributor discounts. A
 * course discount replaces the distributor's general one; they do not add up.
 */
final readonly class PriceBook
{
    /**
     * @param  array<int, int|null>  $listPrices  By course id.
     * @param  array<int, float>  $discounts  By distributor id.
     * @param  array<int, array<int, float>>  $courseDiscounts  By distributor id, then course id.
     */
    private function __construct(private array $listPrices, private array $discounts, private array $courseDiscounts) {}

    public static function load(): self
    {
        $courseDiscounts = [];

        foreach (DB::table('distributor_course_discounts')->get() as $row) {
            $courseDiscounts[(int) $row->distributor_id][(int) $row->course_id] = (float) $row->discount_percent;
        }

        return new self(
            Course::query()->pluck('price_net', 'id')->map(fn ($price) => $price === null ? null : (int) $price)->all(),
            Distributor::query()->pluck('discount_percent', 'id')->map(fn ($percent) => (float) $percent)->all(),
            $courseDiscounts,
        );
    }

    public function discountPercent(int $distributorId, int $courseId): float
    {
        return $this->courseDiscounts[$distributorId][$courseId] ?? $this->discounts[$distributorId] ?? 0.0;
    }

    /** The stored price of a settled item, the current one otherwise; null while the course has no price. */
    public function for(BillingItem $item): ?Price
    {
        if ($item->list_price_net !== null) {
            return new Price($item->list_price_net, (float) $item->discount_percent, $item->price_net);
        }

        $list = $item->course_id === null ? null : ($this->listPrices[$item->course_id] ?? null);

        return $list === null
            ? null
            : new Price($list, $this->discountPercent($item->distributor_id, (int) $item->course_id));
    }
}
