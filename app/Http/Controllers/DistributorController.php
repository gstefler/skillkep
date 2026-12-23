<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Requests\Admin\DistributorRequest;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Distributors and their admins, companies and catalogue (superadmin only, ADR-0008). */
class DistributorController extends Controller
{
    use FlashesGeneratedPassword;

    private const FIELDS = ['id', 'name', 'email', 'vat_id', 'phone'];

    public function index(): Response
    {
        $distributors = Distributor::query()
            ->withCount(['companies', 'admins', 'courses'])
            ->orderBy('name')
            ->paginate(20)
            ->through(fn (Distributor $distributor) => [
                ...$distributor->only(self::FIELDS),
                'companies_count' => $distributor->companies_count,
                'admins_count' => $distributor->admins_count,
                'courses_count' => $distributor->courses_count,
            ]);

        return Inertia::render('distributors/Index', ['distributors' => $distributors]);
    }

    public function create(): Response
    {
        return Inertia::render('distributors/Create');
    }

    public function store(DistributorRequest $request): RedirectResponse
    {
        $distributor = Distributor::query()->create($request->validated());

        $this->flashToast("{$distributor->name} létrehozva. Most felvehet hozzá adminisztrátort.");

        return to_route('distributors.show', $distributor);
    }

    public function show(Distributor $distributor): Response
    {
        return Inertia::render('distributors/Show', [
            'distributor' => $distributor->only(self::FIELDS),
            'companies' => $distributor->companies()
                ->withCount(['learners', 'admins'])
                ->orderBy('name')
                ->get()
                ->map(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'email' => $company->email,
                    'learners_count' => $company->learners_count,
                    'admins_count' => $company->admins_count,
                ]),
            'admins' => $distributor->admins()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'created_at'])
                ->map(fn (User $admin) => [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'created_at' => $admin->created_at?->format('Y. m. d.'),
                ]),
            'courses' => $distributor->courses()
                ->orderBy('title')
                ->get(['courses.id', 'courses.title', 'courses.is_published'])
                ->map(fn (Course $course) => $course->only(['id', 'title', 'is_published'])),
        ]);
    }

    public function edit(Distributor $distributor): Response
    {
        return Inertia::render('distributors/Edit', [
            'distributor' => $distributor->only(self::FIELDS),
        ]);
    }

    public function update(DistributorRequest $request, Distributor $distributor): RedirectResponse
    {
        $distributor->update($request->validated());

        $this->flashToast("{$distributor->name} frissítve.");

        return to_route('distributors.show', $distributor);
    }

    public function destroy(Distributor $distributor): RedirectResponse
    {
        if ($distributor->companies()->exists() || $distributor->admins()->exists()) {
            $this->flashToast('A disztribútor nem törölhető, amíg cégek vagy adminisztrátorok tartoznak hozzá.', 'error');

            return back();
        }

        if ($distributor->billingItems()->exists()) {
            $this->flashToast('A disztribútor nem törölhető, mert elszámolási tételek tartoznak hozzá.', 'error');

            return back();
        }

        $distributor->delete();

        $this->flashToast("{$distributor->name} törölve.");

        return to_route('distributors.index');
    }
}
