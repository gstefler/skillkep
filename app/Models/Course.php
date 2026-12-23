<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Services\Billing\BillingLedger;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_path Cover image on the `public` disk.
 * @property bool $is_published
 * @property bool $sequential_modules
 * @property int|null $price_net List price per learner, in net forints (ADR-0010).
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Enrollment|null $pivot Set when loaded through a user's enrolments.
 */
#[Fillable(['title', 'slug', 'description', 'image_path', 'is_published', 'sequential_modules', 'price_net', 'created_by_user_id'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sequential_modules' => 'boolean',
            'price_net' => 'integer',
        ];
    }

    /** Unsettled billing items keep the price of the deleted course (ADR-0010). */
    protected static function booted(): void
    {
        static::deleting(fn (Course $course) => app(BillingLedger::class)->courseDeleted($course));
    }

    /** @return HasMany<Module, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('order');
    }

    /** @return HasManyThrough<Material, Module, $this> */
    public function materials(): HasManyThrough
    {
        return $this->hasManyThrough(Material::class, Module::class);
    }

    /**
     * Distributors that have the course in their catalogue (ADR-0008). They
     * may make it available to their own companies.
     *
     * @return BelongsToMany<Distributor, $this>
     */
    public function distributors(): BelongsToMany
    {
        return $this->belongsToMany(Distributor::class)->withTimestamps();
    }

    /**
     * Companies the course is available to. Being available does not enrol anyone.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    /**
     * Learners enrolled one by one (ADR-0007).
     *
     * @return BelongsToMany<User, $this, Enrollment>
     */
    public function learners(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Enrollment::class)
            ->withPivot('enrolled_by_user_id')
            ->withTimestamps();
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Courses the given user may manage: all for a superadmin, the own
     * catalogue for a distributor admin, the ones available to the own
     * company for a company admin, none for a learner.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeManageableBy(Builder $query, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->whereHas('distributors', fn (Builder $q) => $q->whereKey($actor->distributor_id));

            return;
        }

        if ($actor->isCompanyAdmin() && $actor->company_id !== null) {
            $query->whereHas('companies', fn (Builder $q) => $q->whereKey($actor->company_id));

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * Companies the actor may make the course available to: companies of the
     * distributors that have it in their catalogue, narrowed to the own
     * distributor's companies for a distributor admin.
     *
     * @return Builder<Company>
     */
    public function assignableCompaniesFor(User $actor): Builder
    {
        return Company::query()
            ->manageableBy($actor)
            ->whereIn('distributor_id', $this->distributors()->select('distributors.id'));
    }

    /**
     * Learners who may be enrolled: learners of the companies the course is
     * available to, narrowed to the ones the actor manages.
     *
     * @return Builder<User>
     */
    public function enrollableLearnersFor(User $actor): Builder
    {
        return User::query()
            ->manageableLearnersFor($actor)
            ->where('role', UserRole::Learner)
            ->whereIn('company_id', $this->companies()->select('companies.id'));
    }

    public function isAvailableTo(?int $companyId): bool
    {
        return $companyId !== null && $this->companies()->whereKey($companyId)->exists();
    }

    public function isInCatalogueOf(?int $distributorId): bool
    {
        return $distributorId !== null && $this->distributors()->whereKey($distributorId)->exists();
    }

    /** A slug made from the title that no other course uses yet. */
    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'kurzus';
        $slug = $base;
        $counter = 2;

        while (self::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /** The cover image's URL, root-relative so it loads on every login address. */
    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : Storage::disk('public')->url($this->image_path);
    }

    /** Remove the stored PDFs, source videos, keys, HLS output and cover image. */
    public function deleteFiles(): void
    {
        if ($this->image_path !== null) {
            Storage::disk('public')->delete($this->image_path);
        }

        foreach ($this->materials()->whereNotNull('hls_directory')->pluck('hls_directory') as $directory) {
            Storage::disk('hls')->deleteDirectory($directory);
        }

        Storage::disk('local')->deleteDirectory("courses/{$this->id}");
    }
}
