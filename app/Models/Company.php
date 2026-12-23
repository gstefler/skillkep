<?php

namespace App\Models;

use App\Enums\LoginMethod;
use App\Enums\UserRole;
use App\Services\Billing\BillingLedger;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A customer company. It always belongs to one distributor (ADR-0008).
 *
 * @property int $id
 * @property int $distributor_id
 * @property string $name
 * @property string $subdomain
 * @property LoginMethod $login_method
 * @property string|null $microsoft_tenant_id
 * @property string|null $google_domain
 * @property string $email
 * @property string|null $vat_id
 * @property string|null $phone
 * @property bool $is_test Left out of billing (ADR-0010); set by a superadmin only.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Distributor $distributor
 */
#[Fillable(['distributor_id', 'name', 'subdomain', 'login_method', 'microsoft_tenant_id', 'google_domain', 'email', 'vat_id', 'phone', 'is_test'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'login_method' => LoginMethod::class,
            'is_test' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Company $company): void {
            if ($company->is_test) {
                app(BillingLedger::class)->testCompanyDeleted($company);
            }
        });
    }

    /**
     * The identity provider's organisation the company's users must come
     * from: the Entra tenant id or the Google Workspace domain.
     */
    public function identityOrganisation(): ?string
    {
        return match ($this->login_method) {
            LoginMethod::Microsoft => $this->microsoft_tenant_id,
            LoginMethod::Google => $this->google_domain,
            LoginMethod::Password => null,
        };
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<User, $this> */
    public function learners(): HasMany
    {
        return $this->hasMany(User::class)->where('role', UserRole::Learner);
    }

    /** @return HasMany<User, $this> */
    public function admins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', UserRole::CompanyAdmin);
    }

    /**
     * Courses available to the company. Learners still need their own enrolment.
     *
     * @return BelongsToMany<Course, $this>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->withTimestamps();
    }

    /**
     * Companies the given user may manage: all for a superadmin, the own
     * distributor's companies for a distributor admin, none for anyone else.
     *
     * @param  Builder<Company>  $query
     */
    public function scopeManageableBy(Builder $query, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->where('distributor_id', $actor->distributor_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }
}
