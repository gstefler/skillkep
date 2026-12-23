<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\BillingItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Taking items out of billing and putting them back (superadmin). Settled items cannot change. */
class ItemController extends Controller
{
    use FlashesGeneratedPassword;

    public function exclude(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...self::ITEM_RULES,
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $count = BillingItem::query()->unsettled()->whereKey($data['item_ids'])->update([
            'excluded_at' => now(),
            'excluded_by_user_id' => $request->user()->id,
            'exclusion_reason' => $data['reason'],
        ]);

        return $this->done($count, count($data['item_ids']), 'kizárva a számlázásból');
    }

    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate(self::ITEM_RULES);

        $count = BillingItem::query()->whereNotNull('excluded_at')->whereKey($data['item_ids'])->update([
            'excluded_at' => null,
            'excluded_by_user_id' => null,
            'exclusion_reason' => null,
        ]);

        return $this->done($count, count($data['item_ids']), 'visszavéve a számlázásba');
    }

    private const ITEM_RULES = [
        'item_ids' => ['required', 'array', 'max:500'],
        'item_ids.*' => ['integer', 'distinct'],
    ];

    private function done(int $count, int $asked, string $what): RedirectResponse
    {
        $skipped = $asked - $count;

        $this->flashToast(
            $skipped === 0 ? "{$count} tétel {$what}." : "{$count} tétel {$what}, {$skipped} tétel nem módosítható.",
            $count === 0 ? 'error' : 'success',
        );

        return back();
    }
}
