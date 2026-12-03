<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(3);

        return [
            'title' => rtrim($title, '.'),
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)),
            'description' => null,
            'is_published' => true,
            'sequential_modules' => false,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(['is_published' => false]);
    }

    /** Put the course in the distributor's catalogue (ADR-0008). */
    public function inCatalogueOf(Distributor $distributor): static
    {
        return $this->afterCreating(fn (Course $course) => $course->distributors()->syncWithoutDetaching([$distributor->id]));
    }

    /** Make the course available to the company (and so to its distributor's catalogue). */
    public function availableTo(Company $company): static
    {
        return $this->afterCreating(fn (Course $course) => self::makeAvailable($course, $company));
    }

    /** Make the course available to the learner's company and enrol the learner. */
    public function enrolling(User $learner): static
    {
        return $this->afterCreating(function (Course $course) use ($learner): void {
            if ($learner->company !== null) {
                self::makeAvailable($course, $learner->company);
            }

            $course->learners()->attach($learner);
        });
    }

    private static function makeAvailable(Course $course, Company $company): void
    {
        $course->distributors()->syncWithoutDetaching([$company->distributor_id]);
        $course->companies()->syncWithoutDetaching([$company->id]);
    }
}
