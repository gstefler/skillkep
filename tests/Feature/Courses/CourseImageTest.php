<?php

namespace Tests\Feature\Courses;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A course's cover image, shown on the learners' course cards. */
class CourseImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_a_superadmin_uploads_replaces_and_removes_the_cover(): void
    {
        $course = Course::factory()->create();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->post(route('manage.courses.image.store', $course), ['image' => UploadedFile::fake()->image('a.jpg', 640, 360)])
            ->assertSessionHasNoErrors();
        $first = $course->fresh()->image_path;
        Storage::disk('public')->assertExists($first);
        $this->assertSame('/storage/'.$first, $course->fresh()->imageUrl());

        $this->post(route('manage.courses.image.store', $course), ['image' => UploadedFile::fake()->image('b.png', 800, 450)])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($course->fresh()->image_path);

        $this->delete(route('manage.courses.image.destroy', $course))->assertRedirect();
        $this->assertNull($course->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_only_images_of_a_usable_size_are_accepted(): void
    {
        $course = Course::factory()->create();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->post(route('manage.courses.image.store', $course), ['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('image');
        $this->post(route('manage.courses.image.store', $course), ['image' => UploadedFile::fake()->image('tiny.jpg', 100, 100)])
            ->assertSessionHasErrors('image');

        $this->assertNull($course->fresh()->image_path);
    }

    public function test_other_admins_cannot_change_the_cover(): void
    {
        $course = Course::factory()->create();
        $this->actingAs(User::factory()->distributorAdmin()->create());

        $this->post(route('manage.courses.image.store', $course), ['image' => UploadedFile::fake()->image('a.jpg', 640, 360)])
            ->assertForbidden();
    }

    public function test_learners_see_the_cover_on_their_course_list(): void
    {
        $learner = User::factory()->create();
        $withCover = Course::factory()->enrolling($learner)->create(['image_path' => 'course-images/x.jpg']);
        $other = Course::factory()->enrolling($learner)->create();

        $this->actingAs($learner)->get(route('courses.index'))->assertInertia(fn ($page) => $page
            ->component('courses/Index')
            ->has('courses', 2)
            ->where('courses', fn ($courses) => collect($courses)->pluck('image_url', 'id')->sortKeys()->all()
                === collect([$withCover->id => '/storage/course-images/x.jpg', $other->id => null])->sortKeys()->all()));
    }

    public function test_deleting_a_course_removes_its_cover(): void
    {
        $course = Course::factory()->create(['image_path' => 'course-images/x.jpg']);
        Storage::disk('public')->put('course-images/x.jpg', 'x');

        $course->deleteFiles();

        Storage::disk('public')->assertMissing('course-images/x.jpg');
    }
}
