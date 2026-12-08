<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Distributor;
use App\Models\User;
use App\Notifications\WelcomeWithPasswordNotification;
use Illuminate\Support\Str;

class UserProvisioningService
{
    /**
     * Create an account and email the login address to the user. Users who
     * sign in with a password get a generated one (also returned, to show
     * once); Microsoft 365 / Google users get an unusable random one.
     *
     * @return array{user: User, password: string|null}
     */
    public function create(
        string $name,
        string $email,
        UserRole $role,
        ?Company $company = null,
        ?User $creator = null,
        ?Distributor $distributor = null,
    ): array {
        $password = Str::password(16, symbols: false);

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => $role,
            'distributor_id' => $distributor?->id,
            'company_id' => $company?->id,
            'created_by_user_id' => $creator?->id,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        if (! $user->usesPassword()) {
            $user->notify(new WelcomeWithPasswordNotification(null));

            return ['user' => $user, 'password' => null];
        }

        $user->notify(new WelcomeWithPasswordNotification($password));

        return ['user' => $user, 'password' => $password];
    }

    public function resetPassword(User $user): string
    {
        $password = Str::password(16, symbols: false);

        $user->forceFill(['password' => $password])->save();
        $user->notify(new WelcomeWithPasswordNotification($password, isReset: true));

        return $password;
    }
}
