<?php

namespace App\Http\Controllers;

use App\Enums\LoginMethod;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Requests\Admin\CompanyRequest;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use App\Services\CourseAccessService;
use App\Services\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Companies: all of them for a superadmin, the own distributor's companies
 * for a distributor admin (ADR-0008).
 */
class CompanyController extends Controller
{
    use FlashesGeneratedPassword;

    private const FIELDS = [
        'id', 'distributor_id', 'name', 'subdomain', 'login_method', 'microsoft_tenant_id', 'google_domain',
        'email', 'vat_id', 'phone', 'is_test',
    ];

    public function __construct(private Portals $portals) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $distributorId = $actor->isSuperAdmin() ? ($request->integer('distributor') ?: null) : null;

        $companies = Company::query()
            ->manageableBy($actor)
            ->when($distributorId, fn ($query) => $query->where('distributor_id', $distributorId))
            ->with('distributor:id,name')
            ->withCount(['learners', 'admins'])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'email' => $company->email,
                'vat_id' => $company->vat_id,
                'phone' => $company->phone,
                'is_test' => $company->is_test,
                'login_url' => $this->portals->companyUrl($company),
                'login_method' => $company->login_method->label(),
                'distributor' => $company->distributor->only(['id', 'name']),
                'learners_count' => $company->learners_count,
                'admins_count' => $company->admins_count,
            ]);

        return Inertia::render('companies/Index', [
            'companies' => $companies,
            'distributors' => $actor->isSuperAdmin() ? $this->distributorOptions() : [],
            'filters' => ['distributor' => $distributorId],
        ]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('companies/Create', [
            'distributors' => $actor->isSuperAdmin() ? $this->distributorOptions() : [],
            'selectedDistributorId' => $actor->isSuperAdmin() ? ($request->integer('distributor') ?: null) : null,
            ...$this->loginOptions(),
        ]);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $actor = $request->user();

        $company = Company::query()->create([
            ...$this->companyData($request),
            'distributor_id' => $actor->isSuperAdmin()
                ? $request->validated('distributor_id')
                : $actor->distributor_id,
        ]);

        $this->flashToast("{$company->name} létrehozva. Most felvehet hozzá tanulókat.");

        return to_route('companies.show', $company);
    }

    public function show(Request $request, Company $company): Response
    {
        Gate::authorize('manage', $company);

        $members = fn (UserRole $role) => $company->users()
            ->where('role', $role)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'created_at'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'uses_password' => $company->login_method === LoginMethod::Password,
                'created_at' => $user->created_at?->format('Y. m. d.'),
            ]);

        return Inertia::render('companies/Show', [
            'company' => [
                ...$company->only(self::FIELDS),
                'login_url' => $this->portals->companyUrl($company),
                'login_method_label' => $company->login_method->label(),
                'distributor' => $company->distributor()->first(['id', 'name'])?->only(['id', 'name']),
            ],
            'learners' => $members(UserRole::Learner),
            'admins' => $members(UserRole::CompanyAdmin),
            'courses' => $company->courses()
                ->orderBy('title')
                ->get(['courses.id', 'courses.title', 'courses.is_published'])
                ->map(fn (Course $course) => $course->only(['id', 'title', 'is_published'])),
        ]);
    }

    public function edit(Request $request, Company $company): Response
    {
        Gate::authorize('manage', $company);

        return Inertia::render('companies/Edit', [
            'company' => $company->only(self::FIELDS),
            'distributors' => $request->user()->isSuperAdmin() ? $this->distributorOptions() : [],
            ...$this->loginOptions(),
        ]);
    }

    public function update(CompanyRequest $request, Company $company, CourseAccessService $access): RedirectResponse
    {
        Gate::authorize('manage', $company);

        $company->fill($this->companyData($request));

        // Only a superadmin may move a company to another distributor; the
        // courses outside the new catalogue are taken away (ADR-0008).
        if ($request->user()->isSuperAdmin()) {
            $company->distributor_id = (int) $request->validated('distributor_id');
        }

        $moved = $company->isDirty('distributor_id');

        // A new identity provider or organisation means new accounts: the
        // users are bound again on their next login (ADR-0005).
        if ($company->isDirty(['login_method', 'microsoft_tenant_id', 'google_domain'])) {
            $company->users()->update(['oauth_provider' => null, 'oauth_subject' => null]);
        }

        $company->save();

        $removed = $moved ? $access->pruneCompany($company) : 0;

        $this->flashToast($removed > 0
            ? "{$company->name} frissítve. {$removed} tanuló hozzáférése megszűnt, mert a kurzusa nincs az új disztribútor kínálatában."
            : "{$company->name} frissítve.");

        return to_route('companies.show', $company);
    }

    public function destroy(Company $company): RedirectResponse
    {
        Gate::authorize('manage', $company);

        if ($company->users()->exists()) {
            $this->flashToast('A cég nem törölhető, amíg felhasználók tartoznak hozzá.', 'error');

            return back();
        }

        $company->delete();

        $this->flashToast("{$company->name} törölve.");

        return to_route('companies.index');
    }

    /**
     * The validated fields; the provider setting of the methods not chosen
     * is cleared.
     *
     * @return array<string, mixed>
     */
    private function companyData(CompanyRequest $request): array
    {
        return [
            'microsoft_tenant_id' => null,
            'google_domain' => null,
            ...$request->safe()->except('distributor_id'),
        ];
    }

    /** @return array{loginMethods: list<array{value: string, label: string, available: bool}>, domain: string} */
    private function loginOptions(): array
    {
        return [
            'loginMethods' => array_map(fn (LoginMethod $method) => $method->toOption(), LoginMethod::cases()),
            'domain' => $this->portals->domain(),
        ];
    }

    /** @return Collection<int, Distributor> */
    private function distributorOptions(): Collection
    {
        return Distributor::query()->orderBy('name')->get(['id', 'name']);
    }
}
