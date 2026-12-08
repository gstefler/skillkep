<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use App\Services\Portals;
use App\Support\Portal;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Requests are sent to the acting user's own login address (ADR-0006),
     * e.g. admin.localhost for a superadmin, as a browser would.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        if ($user instanceof User) {
            $this->onPortal(Portal::for($user));
        }

        return $this;
    }

    /** Send the following requests (and build route URLs) to the given address. */
    protected function onPortal(Portal $portal): static
    {
        URL::forceRootUrl(rtrim(app(Portals::class)->url($portal), '/'));

        return $this;
    }

    protected function onAdminPortal(): static
    {
        return $this->onPortal(Portal::admin());
    }

    protected function onPartnerPortal(): static
    {
        return $this->onPortal(Portal::partner());
    }

    protected function onCompanyPortal(Company $company): static
    {
        return $this->onPortal(Portal::company($company));
    }

    protected function onRootDomain(): static
    {
        return $this->onPortal(Portal::root());
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
