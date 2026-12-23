<?php

namespace App\Enums;

/** The event that makes a learner's course billable (ADR-0010). */
enum BillingTrigger: string
{
    case Enrolment = 'enrolment';
    case Start = 'start';
    case Completion = 'completion';

    public function label(): string
    {
        return match ($this) {
            self::Enrolment => 'Aktiválás',
            self::Start => 'Megkezdés',
            self::Completion => 'Sikeres teljesítés',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Enrolment => 'A tanuló beiratkoztatásakor azonnal számlázható.',
            self::Start => 'Akkor számlázható, amikor a tanuló elindítja a képzés első tesztjét.',
            self::Completion => 'Akkor számlázható, amikor a tanuló a képzés összes tesztjét sikeresen teljesítette.',
        };
    }

    /** The billing_items column holding the date of the event. */
    public function column(): string
    {
        return match ($this) {
            self::Enrolment => 'enrolled_at',
            self::Start => 'started_at',
            self::Completion => 'completed_at',
        };
    }

    /** @return array{value: string, label: string, description: string} */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'description' => $this->description()];
    }
}
