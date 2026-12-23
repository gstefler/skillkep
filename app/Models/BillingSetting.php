<?php

namespace App\Models;

use App\Enums\BillingTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The operator's billing settings: a single row (ADR-0010).
 *
 * @property int $id
 * @property BillingTrigger $billable_on
 * @property int $vat_percent
 */
#[Fillable(['billable_on', 'vat_percent'])]
class BillingSetting extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'billable_on' => 'enrolment',
        'vat_percent' => 27,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'billable_on' => BillingTrigger::class,
            'vat_percent' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? new self;
    }
}
