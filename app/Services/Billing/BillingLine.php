<?php

namespace App\Services\Billing;

use App\Enums\BillingStatus;
use App\Models\BillingItem;
use Carbon\CarbonInterface;

/** A billing item with its status and price worked out. Settled items show the names they were billed with. */
final readonly class BillingLine
{
    public string $company;

    public string $course;

    public string $learner;

    public string $distributor;

    public function __construct(
        public BillingItem $item,
        public BillingStatus $status,
        public ?Price $price,
        public int $vatPercent,
        public CarbonInterface $date,
    ) {
        $settled = $item->settlement !== null;

        $this->company = $settled ? $item->company_name : ($item->company->name ?? $item->company_name);
        $this->course = $settled ? $item->course_title : ($item->course->title ?? $item->course_title);
        $this->learner = $settled ? $item->learner_name : ($item->user->name ?? $item->learner_name);
        $this->distributor = $item->settlement->distributor_name ?? $item->distributor->name;
    }

    public function isBillable(): bool
    {
        return $this->status->isBillable();
    }

    public function list(): int
    {
        return $this->isBillable() ? ($this->price->list ?? 0) : 0;
    }

    public function net(): int
    {
        return $this->isBillable() ? ($this->price->net ?? 0) : 0;
    }

    /** The learner, also after the account is deleted. */
    public function learnerKey(): string
    {
        return $this->item->user_id === null ? $this->item->learner_email : (string) $this->item->user_id;
    }

    public function companyKey(): string
    {
        return $this->item->company_id === null ? $this->company : (string) $this->item->company_id;
    }

    public function courseKey(): string
    {
        return $this->item->course_id === null ? $this->course : (string) $this->item->course_id;
    }

    /**
     * The invoice line the item ends up on: VAT is rounded once per invoice
     * line, so report totals match the invoices.
     */
    public function invoiceLineKey(): string
    {
        return implode('|', [
            $this->item->distributor_id,
            $this->item->settlement_id ?? 'open',
            $this->courseKey(),
            $this->price?->net,
            $this->vatPercent,
        ]);
    }
}
