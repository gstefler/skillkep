<?php

namespace App\Http\Controllers\Billing;

use App\Enums\BillingTrigger;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\BillingSetting;
use App\Models\Course;
use App\Models\Distributor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * List prices, distributor discounts and the billing settings (superadmin).
 * Changes apply to every item that is not settled yet, never to settled ones.
 */
class PricingController extends Controller
{
    use FlashesGeneratedPassword;

    private const PERCENT_RULES = ['numeric', 'min:0', 'max:100', 'decimal:0,2'];

    public function index(): Response
    {
        $settings = BillingSetting::current();

        return Inertia::render('billing/Pricing', [
            'courses' => Course::query()->orderBy('title')->get(['id', 'title', 'is_published', 'price_net']),
            'distributors' => Distributor::query()
                ->withCount('courseDiscounts')
                ->orderBy('name')
                ->get()
                ->map(fn (Distributor $distributor) => [
                    'id' => $distributor->id,
                    'name' => $distributor->name,
                    'discount_percent' => (float) $distributor->discount_percent,
                    'course_discounts_count' => (int) $distributor->course_discounts_count,
                ]),
            'settings' => [
                'billable_on' => $settings->billable_on->value,
                'vat_percent' => $settings->vat_percent,
            ],
            'triggers' => array_map(fn (BillingTrigger $trigger) => $trigger->toOption(), BillingTrigger::cases()),
        ]);
    }

    public function prices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array'],
            'prices.*.id' => ['required', 'integer', 'distinct', 'exists:courses,id'],
            'prices.*.price_net' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], attributes: ['prices.*.price_net' => 'egységár']);

        DB::transaction(function () use ($data): void {
            foreach ($data['prices'] as $row) {
                Course::query()->whereKey($row['id'])->update(['price_net' => $row['price_net'] ?? null]);
            }
        });

        $this->flashToast('Az alapárak frissültek. A lezárt elszámolások nem változtak.');

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billable_on' => ['required', Rule::enum(BillingTrigger::class)],
            'vat_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ], attributes: ['billable_on' => 'számlázhatóság feltétele', 'vat_percent' => 'áfakulcs']);

        BillingSetting::current()->fill($data)->save();

        $this->flashToast('Az elszámolási beállítások frissültek. A lezárt elszámolások nem változtak.');

        return back();
    }

    public function editDiscounts(Distributor $distributor): Response
    {
        $discounts = $distributor->courseDiscounts()->pluck('distributor_course_discounts.discount_percent', 'courses.id');

        return Inertia::render('billing/Discounts', [
            'distributor' => [
                'id' => $distributor->id,
                'name' => $distributor->name,
                'discount_percent' => (float) $distributor->discount_percent,
            ],
            'courses' => Course::query()->orderBy('title')->get(['id', 'title', 'price_net'])->map(fn (Course $course) => [
                'id' => $course->id,
                'title' => $course->title,
                'price_net' => $course->price_net,
                'discount_percent' => isset($discounts[$course->id]) ? (float) $discounts[$course->id] : null,
            ]),
        ]);
    }

    public function updateDiscounts(Request $request, Distributor $distributor): RedirectResponse
    {
        $data = $request->validate([
            'discount_percent' => ['required', ...self::PERCENT_RULES],
            'courses' => ['present', 'array'],
            'courses.*.id' => ['required', 'integer', 'distinct', 'exists:courses,id'],
            'courses.*.discount_percent' => ['nullable', ...self::PERCENT_RULES],
        ], attributes: ['discount_percent' => 'általános kedvezmény', 'courses.*.discount_percent' => 'kedvezmény']);

        // An empty field means the general discount applies to the course.
        $courseDiscounts = [];

        foreach ($data['courses'] as $row) {
            if (isset($row['discount_percent'])) {
                $courseDiscounts[(int) $row['id']] = ['discount_percent' => $row['discount_percent']];
            }
        }

        DB::transaction(function () use ($data, $distributor, $courseDiscounts): void {
            $distributor->update(['discount_percent' => $data['discount_percent']]);
            $distributor->courseDiscounts()->sync($courseDiscounts);
        });

        $this->flashToast("{$distributor->name} kedvezményei frissültek. A lezárt elszámolások nem változtak.");

        return to_route('billing.pricing.index');
    }
}
