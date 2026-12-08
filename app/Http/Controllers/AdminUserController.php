<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Models\Company;
use App\Models\Distributor;
use App\Models\User;
use App\Services\UserProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin accounts (ADR-0008). A superadmin sees and creates every kind; a
 * distributor admin sees the own distributor's admins and the admins of its
 * companies, and may add both.
 */
class AdminUserController extends Controller
{
    use FlashesGeneratedPassword;

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $admins = User::query()
            ->visibleAdminsFor($actor)
            ->with(['company:id,name,login_method', 'distributor:id,name'])
            ->orderBy('name')
            ->paginate(20)
            ->through(fn (User $admin) => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'uses_password' => $admin->usesPassword(),
                'role' => $admin->role->toOption(),
                'company' => $admin->company?->only(['id', 'name']),
                'distributor' => $admin->distributor?->only(['id', 'name']),
                'created_at' => $admin->created_at?->format('Y. m. d.'),
                'can_manage' => $actor->can('manage', $admin),
            ]);

        return Inertia::render('admins/Index', ['admins' => $admins]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        $selectedDistributorId = $actor->isSuperAdmin() ? ($request->integer('distributor') ?: null) : null;

        return Inertia::render('admins/Create', [
            'roles' => [UserRole::CompanyAdmin->toOption(), UserRole::DistributorAdmin->toOption()],
            'selectedRole' => $selectedDistributorId !== null
                ? UserRole::DistributorAdmin->value
                : UserRole::CompanyAdmin->value,
            'companies' => Company::query()->manageableBy($actor)->orderBy('name')->get(['id', 'name']),
            'selectedCompanyId' => $request->integer('company') ?: null,
            'distributors' => $actor->isSuperAdmin()
                ? Distributor::query()->orderBy('name')->get(['id', 'name'])
                : [],
            'ownDistributor' => $actor->distributor?->name,
            'selectedDistributorId' => $selectedDistributorId,
        ]);
    }

    public function store(StoreAdminRequest $request, UserProvisioningService $provisioner): RedirectResponse
    {
        $actor = $request->user();
        $role = UserRole::from($request->validated('role'));

        abort_if($actor->isDistributorAdmin() && $actor->distributor === null, 403, 'Az adminisztrátorhoz nem tartozik disztribútor.');

        ['user' => $user, 'password' => $password] = $role === UserRole::CompanyAdmin
            ? $provisioner->create(
                name: $request->validated('name'),
                email: $request->validated('email'),
                role: $role,
                company: Company::query()->manageableBy($actor)->whereKey($request->validated('company_id'))->firstOrFail(),
                creator: $actor,
            )
            : $provisioner->create(
                name: $request->validated('name'),
                email: $request->validated('email'),
                role: $role,
                distributor: $actor->isSuperAdmin()
                    ? Distributor::query()->whereKey($request->validated('distributor_id'))->firstOrFail()
                    : $actor->distributor,
                creator: $actor,
            );

        $this->flashGeneratedPassword($user, $password);
        $this->flashToast("{$user->name} adminisztrátor létrehozva.");

        return to_route('admins.index');
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        abort_unless($user->isCompanyAdmin() || $user->isDistributorAdmin(), 404);

        $user->delete();

        $this->flashToast("{$user->name} törölve.");

        return back();
    }
}
