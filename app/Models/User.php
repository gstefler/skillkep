<?php

namespace App\Models;

use App\Enums\LoginMethod;
use App\Enums\UserRole;
use App\Services\Billing\BillingLedger;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property int|null $distributor_id
 * @property int|null $company_id
 * @property int|null $created_by_user_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $oauth_provider
 * @property string|null $oauth_subject
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Distributor|null $distributor
 * @property-read Company|null $company
 * @property-read User|null $createdBy
 */
#[Fillable(['name', 'email', 'password', 'role', 'distributor_id', 'company_id', 'created_by_user_id'])]
#[Hidden(['password', 'remember_token', 'oauth_provider', 'oauth_subject'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /** The billing items of a deleted learner stay (ADR-0010). */
    protected static function booted(): void
    {
        static::deleting(fn (User $user) => app(BillingLedger::class)->learnerDeleted($user));
    }

    public function isLearner(): bool
    {
        return $this->role === UserRole::Learner;
    }

    public function isCompanyAdmin(): bool
    {
        return $this->role === UserRole::CompanyAdmin;
    }

    public function isDistributorAdmin(): bool
    {
        return $this->role === UserRole::DistributorAdmin;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /** Every admin role may use the administration screens. */
    public function canAdminister(): bool
    {
        return ! $this->isLearner();
    }

    /**
     * How the user signs in: admins above companies always with a password,
     * company users with their company's method (ADR-0005).
     */
    public function loginMethod(): LoginMethod
    {
        if ($this->company_id === null) {
            return LoginMethod::Password;
        }

        return $this->company->login_method;
    }

    public function usesPassword(): bool
    {
        return $this->loginMethod() === LoginMethod::Password;
    }

    /**
     * Password reset links are only sent to users who sign in with a
     * password, and they point to the user's own login address.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        if ($this->usesPassword()) {
            parent::sendPasswordResetNotification($token);
        }
    }

    /** Superadmins and distributor admins manage companies and their admins. */
    public function canManageCompanies(): bool
    {
        return $this->isSuperAdmin() || $this->isDistributorAdmin();
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by_user_id');
    }

    /** @return HasMany<User, $this> */
    public function createdUsers(): HasMany
    {
        return $this->hasMany(self::class, 'created_by_user_id');
    }

    /**
     * Courses the learner is enrolled in (ADR-0007).
     *
     * @return BelongsToMany<Course, $this, Enrollment>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)
            ->using(Enrollment::class)
            ->withPivot('enrolled_by_user_id')
            ->withTimestamps();
    }

    /** @return HasMany<Attempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /**
     * Courses the learner can open right now: enrolled, published, and
     * still available to the learner's company.
     *
     * @return BelongsToMany<Course, $this, Enrollment>
     */
    public function accessibleCourses(): BelongsToMany
    {
        return $this->courses()
            ->where('courses.is_published', true)
            ->whereHas('companies', fn ($query) => $query->whereKey($this->company_id ?? 0));
    }

    /**
     * Learners the given user may manage: everyone for a superadmin, the
     * learners of the own distributor's companies for a distributor admin,
     * the own company's learners for a company admin, nobody for a learner.
     *
     * @param  Builder<User>  $query
     */
    public function scopeManageableLearnersFor(Builder $query, User $actor): void
    {
        $query->where('role', UserRole::Learner);

        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->whereIn('company_id', Company::query()->select('id')->where('distributor_id', $actor->distributor_id));

            return;
        }

        if ($actor->isCompanyAdmin() && $actor->company_id !== null) {
            $query->where('company_id', $actor->company_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * Admin accounts the given user may see on the admin list: every admin
     * (superadmins included) for a superadmin; for a distributor admin the
     * own distributor's admins and the admins of its companies.
     *
     * @param  Builder<User>  $query
     */
    public function scopeVisibleAdminsFor(Builder $query, User $actor): void
    {
        $query->where('role', '!=', UserRole::Learner);

        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q
                    ->where('role', UserRole::DistributorAdmin)
                    ->where('distributor_id', $actor->distributor_id))
                ->orWhere(fn (Builder $q) => $q
                    ->where('role', UserRole::CompanyAdmin)
                    ->whereIn('company_id', Company::query()->select('id')->where('distributor_id', $actor->distributor_id))));

            return;
        }

        $query->whereRaw('1 = 0');
    }
}
