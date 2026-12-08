<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use App\Services\Portals;
use App\Support\Portal;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Password login only where the address allows it (admin, partner,
        // and companies on email + password), and only for the accounts that
        // belong to that address (ADR-0006).
        Fortify::authenticateUsing(function (Request $request): ?User {
            $portal = app(Portal::class);

            if (! $portal->allowsPasswordLogin()) {
                return null;
            }

            $user = User::query()->where('email', $request->string(Fortify::username())->toString())->first();

            return $user !== null
                && Hash::check($request->string('password')->toString(), $user->password)
                && $portal->admits($user)
                ? $user
                : null;
        });

        // Reset links go to the user's own login address, wherever they
        // were requested.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => app(Portals::class)->userUrl(
            $user,
            '/reset-password/'.$token.'?email='.urlencode($user->email),
        ));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(function (Request $request) {
            $portal = app(Portal::class);

            return Inertia::render('auth/Login', [
                'canResetPassword' => $portal->allowsPasswordLogin() && Features::enabled(Features::resetPasswords()),
                'status' => $request->session()->get('status'),
                'error' => $request->session()->get('loginError'),
                'loginMethod' => $portal->loginMethod()?->value,
                'loginMethodLabel' => $portal->loginMethod()?->label(),
                'organisation' => $portal->toArray()['name'],
            ]);
        });

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

    }
}
