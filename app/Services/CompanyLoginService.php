<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\CompanyLoginException;
use App\Models\Company;
use App\Models\User;
use App\Support\ExternalIdentity;

/**
 * Decides which user a Microsoft 365 / Google account signs in as
 * (ADR-0005). The account must come from the company's tenant or Workspace
 * domain, and its email must belong to one of the company's provisioned
 * users (no self-registration, ADR-0002). On first login the account id is
 * bound to the user; later logins are matched by that id, never by the
 * email claim alone.
 */
class CompanyLoginService
{
    /**
     * @throws CompanyLoginException
     */
    public function resolve(Company $company, ExternalIdentity $identity): User
    {
        if ($company->login_method !== $identity->provider) {
            throw new CompanyLoginException("A(z) {$company->name} nem {$identity->provider->label()} fiókkal lép be.");
        }

        $expected = $company->identityOrganisation();
        if ($expected === null || $identity->organisation === null || strtolower($expected) !== $identity->organisation) {
            throw new CompanyLoginException("Ez a {$identity->provider->label()} fiók nem a(z) {$company->name} szervezetéhez tartozik. Jelentkezzen be a céges fiókjával.");
        }

        $members = $company->users()->whereIn('role', [UserRole::Learner, UserRole::CompanyAdmin]);

        $bound = (clone $members)
            ->where('oauth_provider', $identity->provider->value)
            ->where('oauth_subject', $identity->subject)
            ->first();

        if ($bound !== null) {
            return $bound;
        }

        $email = strtolower(trim((string) $identity->email));
        $user = $email === '' ? null : (clone $members)->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            throw new CompanyLoginException("A(z) {$identity->email} fiók nincs felvéve a(z) {$company->name} felhasználói közé. Kérje meg a cég adminisztrátorát, hogy vegye fel.");
        }

        if ($user->oauth_provider === $identity->provider->value && $user->oauth_subject !== null) {
            throw new CompanyLoginException('Ehhez a felhasználóhoz már egy másik céges fiók tartozik. Kérje meg a cég adminisztrátorát, hogy ellenőrizze a fiókot.');
        }

        $elsewhere = User::query()
            ->where('oauth_provider', $identity->provider->value)
            ->where('oauth_subject', $identity->subject)
            ->exists();

        if ($elsewhere) {
            throw new CompanyLoginException('Ez a céges fiók már egy másik felhasználóhoz tartozik.');
        }

        $user->forceFill([
            'oauth_provider' => $identity->provider->value,
            'oauth_subject' => $identity->subject,
        ])->save();

        return $user;
    }
}
