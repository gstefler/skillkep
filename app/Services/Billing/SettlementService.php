<?php

namespace App\Services\Billing;

use App\Enums\BillingStatus;
use App\Models\BillingItem;
use App\Models\BillingSetting;
use App\Models\BillingSettlement;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a distributor's billing period (ADR-0010). An item belongs to at
 * most one settlement, which is what rules out billing it twice.
 */
class SettlementService
{
    /**
     * Settle the distributor's open items of the period at today's prices.
     *
     * @param  array{count: int, net: int}  $expected  What the superadmin saw on the preview.
     *
     * @throws ValidationException
     */
    public function close(Distributor $distributor, string $from, string $to, User $actor, array $expected): BillingSettlement
    {
        return DB::transaction(function () use ($distributor, $from, $to, $actor, $expected): BillingSettlement {
            $settings = BillingSetting::current();
            $trigger = $settings->billable_on;
            $filters = new BillingFilters(distributorId: $distributor->id, from: $from, to: $to, status: BillingStatus::Open);

            // The lock makes a second, simultaneous closing wait and then skip these items.
            $items = $filters->apply(BillingItem::query(), $trigger)
                ->lockForUpdate()
                ->get()
                ->load(['company:id,name', 'course:id,title', 'user:id,name,email']);

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['period' => 'Ebben az időszakban nincs számlázandó tétel.']);
            }

            $book = PriceBook::load();
            $prices = $items->mapWithKeys(fn (BillingItem $item) => [$item->id => $book->for($item)]);

            if ($prices->contains(null)) {
                throw ValidationException::withMessages(['period' => 'Van olyan képzés az időszakban, amelynek nincs ára. Előbb adja meg az árát.']);
            }

            if ($items->count() !== $expected['count'] || $prices->sum('net') !== $expected['net']) {
                throw ValidationException::withMessages(['period' => 'A tételek vagy az árak közben megváltoztak. Ellenőrizze újra az összesítőt, majd zárja le az időszakot.']);
            }

            $settlement = BillingSettlement::query()->create([
                'distributor_id' => $distributor->id,
                'distributor_name' => $distributor->name,
                'distributor_vat_id' => $distributor->vat_id,
                'period_start' => $from,
                'period_end' => $to,
                'billable_on' => $trigger,
                'vat_percent' => $settings->vat_percent,
                'closed_by_user_id' => $actor->id,
                'closed_at' => now(),
            ]);

            foreach ($items as $item) {
                /** @var Price $price */
                $price = $prices[$item->id];

                $item->update([
                    'settlement_id' => $settlement->id,
                    'billable_at' => $item->getAttribute($trigger->column()),
                    'list_price_net' => $price->list,
                    'discount_percent' => $price->discountPercent,
                    'price_net' => $price->net,
                    'company_name' => $item->company->name ?? $item->company_name,
                    'course_title' => $item->course->title ?? $item->course_title,
                    'learner_name' => $item->user->name ?? $item->learner_name,
                    'learner_email' => $item->user->email ?? $item->learner_email,
                ]);
            }

            return $settlement;
        });
    }

    /**
     * Undo a closing that has no invoice yet: its items become billable
     * again at the current prices. Items of a deleted course keep theirs,
     * because there is no other price left.
     */
    public function reopen(BillingSettlement $settlement): bool
    {
        return DB::transaction(function () use ($settlement): bool {
            $locked = BillingSettlement::query()->lockForUpdate()->find($settlement->id);

            if ($locked === null || $locked->isInvoiced()) {
                return false;
            }

            $locked->items()->whereNotNull('course_id')->update([
                'list_price_net' => null, 'discount_percent' => null, 'price_net' => null,
            ]);
            $locked->items()->update(['settlement_id' => null, 'billable_at' => null]);
            $locked->delete();

            return true;
        });
    }
}
