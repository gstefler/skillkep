<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\DistributorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A distribution channel that sells courses to its own companies (ADR-0008).
 * It has admins only: no learners, and no access to course content.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $vat_id
 * @property string|null $phone
 * @property string $discount_percent General discount on list prices (ADR-0010).
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'vat_id', 'phone', 'discount_percent'])]
class Distributor extends Model
{
    /** @use HasFactory<DistributorFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:2',
        ];
    }

    /** @return HasMany<Company, $this> */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    /** @return HasMany<BillingItem, $this> */
    public function billingItems(): HasMany
    {
        return $this->hasMany(BillingItem::class);
    }

    /**
     * Courses with a discount of their own, which replaces the general one.
     *
     * @return BelongsToMany<Course, $this>
     */
    public function courseDiscounts(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'distributor_course_discounts')
            ->withPivot('discount_percent')
            ->withTimestamps();
    }

    /** @return HasMany<User, $this> */
    public function admins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', UserRole::DistributorAdmin);
    }

    /**
     * The catalogue: courses the superadmin made available to the
     * distributor, which it may pass on to its companies.
     *
     * @return BelongsToMany<Course, $this>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->withTimestamps();
    }
}
