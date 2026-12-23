<?php

namespace App\Enums;

/** Where a billing item stands on its way to an invoice (ADR-0010). */
enum BillingStatus: string
{
    case Pending = 'pending';
    case Open = 'open';
    case Closed = 'closed';
    case Invoiced = 'invoiced';
    case Excluded = 'excluded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Még nem számlázható',
            self::Open => 'Számlázandó',
            self::Closed => 'Lezárva, számlára vár',
            self::Invoiced => 'Kiszámlázva',
            self::Excluded => 'Kizárva',
        };
    }

    /** Whether the item's price counts in the totals. */
    public function isBillable(): bool
    {
        return in_array($this, [self::Open, self::Closed, self::Invoiced], true);
    }

    /** @return array{value: string, label: string} */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label()];
    }
}
