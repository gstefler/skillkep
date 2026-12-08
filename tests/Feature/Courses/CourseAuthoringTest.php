<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseUploadStatus;
use App\Enums\MaterialType;
use App\Enums\VideoStatus;
use App\Jobs\TranscodeVideo;
use App\Models\Attempt;
use App\Models\Company;
use App\Models\Course;
use App\Models\CourseUpload;
use App\Models\Material;
use App\Models\Module;
use App\Models\Test;
use App\Models\User;
use App\Services\CourseStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ADR-0009: a superadmin builds a course from scratch and edits any course's
 * modules, materials and tests in the app.
 */
class CourseAuthoringTest extends TestCase
{
    use BuildsCourseArchives, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('hls');
        Queue::fake([TranscodeVideo::class]);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param  list<string>  $titles
     * @return list<Module>
     */
    private function modules(Course $course, array $titles): array
    {
        return array_map(
            fn (string $title, int $index) => Module::factory()->for($course)->create(['title' => $title, 'order' => $index + 1]),
            $titles,
            array_keys($titles),
        );
    }

    /** @return list<string> */
    private function moduleTitles(Course $course): array
    {
        return $course->modules()->pluck('title')->all();
    }

    public function test_a_superadmin_creates_an_empty_draft_course(): void
    {
        $superAdmin = $this->superAdmin();
        Course::factory()->create(['slug' => 'munkavedelem']);

        $this->get(route('manage.courses.create'))
            ->assertInertia(fn ($page) => $page->component('manage/courses/Create'));

        $response = $this->post(route('manage.courses.store'), [
            'title' => 'Munkavédelem',
            'description' => 'Alapok',
            'sequential_modules' => '1',
        ]);

        $course = Course::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('manage.courses.edit', $course));

        $this->assertSame('Munkavédelem', $course->title);
        $this->assertSame('munkavedelem-2', $course->slug);
        $this->assertFalse($course->is_published);
        $this->assertTrue($course->sequential_modules);
        $this->assertSame($superAdmin->id, $course->created_by_user_id);

        $this->get(route('manage.courses.edit', $course))
            ->assertInertia(fn ($page) => $page
                ->component('manage/courses/Edit')
                ->where('course.title', 'Munkavédelem')
                ->has('modules', 0));
    }

    public function test_other_admins_cannot_create_or_edit_courses(): void
    {
        $company = Company::factory()->create();
        $course = Course::factory()->availableTo($company)->create();
        $module = Module::factory()->for($course)->create();

        $admins = [
            User::factory()->distributorAdmin()->create(['distributor_id' => $company->distributor_id]),
            User::factory()->companyAdmin()->create(['company_id' => $company->id]),
        ];

        foreach ($admins as $admin) {
            $this->actingAs($admin);

            $this->get(route('manage.courses.create'))->assertForbidden();
            $this->post(route('manage.courses.store'), ['title' => 'X'])->assertForbidden();
            $this->get(route('manage.courses.edit', $course))->assertForbidden();
            $this->patch(route('manage.courses.update', $course), ['title' => 'X'])->assertForbidden();
            $this->post(route('manage.courses.modules.store', $course), ['title' => 'X'])->assertForbidden();
            $this->get(route('manage.modules.edit', $module))->assertForbidden();
            $this->delete(route('manage.modules.destroy', $module))->assertForbidden();
            $this->post(route('manage.modules.test.store', $module))->assertForbidden();
            $this->postJson(route('manage.modules.material-uploads.store', $module), [
                'filename' => 'a.pdf', 'size' => 10, 'last_modified' => 1,
            ])->assertForbidden();
        }

        $this->assertSame(1, Course::query()->count());
        $this->assertSame(1, Module::query()->count());
    }

    public function test_the_course_page_shows_editing_only_to_superadmins(): void
    {
        $company = Company::factory()->create();
        $course = Course::factory()->availableTo($company)->create();

        $this->actingAs(User::factory()->companyAdmin()->create(['company_id' => $company->id]))
            ->get(route('manage.courses.show', $course))
            ->assertInertia(fn ($page) => $page->where('canEdit', false));

        $this->superAdmin();
        $this->get(route('manage.courses.show', $course))
            ->assertInertia(fn ($page) => $page->where('canEdit', true));
    }

    public function test_modules_are_appended_and_open_in_the_module_editor(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create(['sequential_modules' => true]);

        $this->post(route('manage.courses.modules.store', $course), ['title' => 'Első'])->assertRedirect();
        $response = $this->post(route('manage.courses.modules.store', $course), ['title' => 'Második']);

        [$first, $second] = $course->modules()->get()->all();
        $response->assertRedirect(route('manage.modules.edit', $second));

        $this->assertSame([1, 2], [$first->order, $second->order]);
        $this->assertNull($first->prerequisite_module_id);
        $this->assertSame($first->id, $second->prerequisite_module_id);

        $this->get(route('manage.modules.edit', $second))
            ->assertInertia(fn ($page) => $page
                ->component('manage/modules/Edit')
                ->where('module.position', 2)
                ->where('previousModule.id', $first->id)
                ->where('nextModule', null)
                ->where('prerequisiteOptions.0.id', $first->id)
                ->has('prerequisiteOptions', 1));
    }

    public function test_reordering_sequential_modules_rechains_their_prerequisites(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create(['sequential_modules' => true]);
        [$a, $b, $c] = $this->modules($course, ['A', 'B', 'C']);

        $this->put(route('manage.courses.modules.order', $course), ['module_ids' => [$c->id, $a->id, $b->id]])
            ->assertRedirect();

        $this->assertSame(['C', 'A', 'B'], $this->moduleTitles($course));
        $this->assertNull($c->fresh()->prerequisite_module_id);
        $this->assertSame($c->id, $a->fresh()->prerequisite_module_id);
        $this->assertSame($a->id, $b->fresh()->prerequisite_module_id);
    }

    public function test_reordering_drops_a_prerequisite_that_would_come_later(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create();
        [$a, $b] = $this->modules($course, ['A', 'B']);
        $b->update(['prerequisite_module_id' => $a->id]);

        $this->put(route('manage.courses.modules.order', $course), ['module_ids' => [$b->id, $a->id]]);

        $this->assertNull($b->fresh()->prerequisite_module_id);
    }

    public function test_a_reorder_must_list_exactly_the_courses_modules(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create();
        [$a, $b] = $this->modules($course, ['A', 'B']);
        $foreign = Module::factory()->create();

        $this->put(route('manage.courses.modules.order', $course), ['module_ids' => [$b->id]])
            ->assertSessionHasErrors('module_ids');
        $this->put(route('manage.courses.modules.order', $course), ['module_ids' => [$b->id, $a->id, $foreign->id]])
            ->assertSessionHasErrors('module_ids');

        $this->assertSame(['A', 'B'], $this->moduleTitles($course));
    }

    public function test_a_module_prerequisite_must_be_an_earlier_module_of_the_course(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create();
        [$a, $b, $c] = $this->modules($course, ['A', 'B', 'C']);
        $foreign = Module::factory()->create(['order' => 1]);

        $this->patch(route('manage.modules.update', $b), ['title' => 'B', 'prerequisite_module_id' => $c->id])
            ->assertSessionHasErrors('prerequisite_module_id');
        $this->patch(route('manage.modules.update', $b), ['title' => 'B', 'prerequisite_module_id' => $foreign->id])
            ->assertSessionHasErrors('prerequisite_module_id');

        $this->patch(route('manage.modules.update', $b), [
            'title' => 'B modul',
            'description' => 'Leírás',
            'prerequisite_module_id' => $a->id,
        ])->assertSessionHasNoErrors();

        $b->refresh();
        $this->assertSame('B modul', $b->title);
        $this->assertSame('Leírás', $b->description);
        $this->assertSame($a->id, $b->prerequisite_module_id);
    }

    public function test_deleting_a_module_removes_its_content_and_closes_the_gap(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create(['sequential_modules' => true]);
        [$a, $b, $c] = $this->modules($course, ['A', 'B', 'C']);
        app(CourseStructure::class)->normalise($course);

        $material = Material::factory()->for($b)->create(['path' => "courses/{$course->id}/materials/1/document.pdf"]);
        Storage::disk('local')->put($material->path, '%PDF-1.4');
        $test = Test::factory()->for($b)->create();
        Attempt::factory()->create(['test_id' => $test->id]);

        $this->delete(route('manage.modules.destroy', $b))
            ->assertRedirect(route('manage.courses.edit', $course));

        $this->assertModelMissing($b);
        $this->assertModelMissing($material);
        $this->assertSame(0, Attempt::query()->count());
        Storage::disk('local')->assertMissing($material->path);

        $this->assertSame(['A', 'C'], $this->moduleTitles($course));
        $this->assertSame(2, $c->fresh()->order);
        $this->assertSame($a->id, $c->fresh()->prerequisite_module_id);
    }

    public function test_turning_off_sequential_modules_unlocks_them(): void
    {
        $this->superAdmin();
        $course = Course::factory()->create(['sequential_modules' => true]);
        [, $b] = $this->modules($course, ['A', 'B']);
        app(CourseStructure::class)->normalise($course);

        $this->patch(route('manage.courses.sequential-modules', $course));
        $this->assertNull($b->fresh()->prerequisite_module_id);

        $this->patch(route('manage.courses.sequential-modules', $course));
        $this->assertNotNull($b->fresh()->prerequisite_module_id);
    }

    public function test_an_empty_course_cannot_be_published(): void
    {
        $this->superAdmin();
        $course = Course::factory()->unpublished()->create();

        $this->patch(route('manage.courses.publish', $course))->assertRedirect();
        $this->assertFalse($course->fresh()->is_published);

        Module::factory()->for($course)->create();
        $this->patch(route('manage.courses.publish', $course));
        $this->assertTrue($course->fresh()->is_published);
    }

    // --- Materials ---------------------------------------------------------------

    /**
     * Send a material file through the chunked upload and return the
     * completion response.
     */
    private function uploadMaterial(Module $module, string $filename, string $contents): TestResponse
    {
        $start = $this->postJson(route('manage.modules.material-uploads.store', $module), [
            'filename' => $filename,
            'size' => strlen($contents),
            'last_modified' => 1_700_000_000,
        ])->assertCreated();

        $upload = CourseUpload::query()->findOrFail($start->json('id'));
        $this->assertSame($module->id, $upload->module_id);
        $this->assertNull($upload->pass_score);

        foreach (str_split($contents, CourseUpload::CHUNK_SIZE) as $index => $chunk) {
            $this->putChunk($upload, $index, $chunk)->assertOk();
        }

        return $this->postJson(route('manage.courses.uploads.complete', $upload));
    }

    public function test_an_uploaded_pdf_becomes_the_last_material_of_the_module(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create();
        Material::factory()->for($module)->create(['order' => 1]);

        $this->uploadMaterial($module, 'Kézikönyv.pdf', '%PDF-1.7 tartalom')
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('material.title', 'Kézikönyv');

        $material = $module->materials()->get()->last();
        $this->assertSame('Kézikönyv', $material->title);
        $this->assertSame(MaterialType::Pdf, $material->type);
        $this->assertSame(2, $material->order);
        $this->assertSame("courses/{$module->course_id}/materials/{$material->id}/document.pdf", $material->path);
        $this->assertSame('%PDF-1.7 tartalom', Storage::disk('local')->get($material->path));

        $upload = CourseUpload::query()->sole();
        $this->assertSame(CourseUploadStatus::Completed, $upload->status);
        $this->assertSame($material->id, $upload->material_id);
        Storage::disk('local')->assertMissing("course-uploads/{$upload->id}");
        Queue::assertNothingPushed();
    }

    public function test_an_uploaded_video_is_queued_for_transcoding(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create();
        $mp4 = "\x00\x00\x00\x20ftypisom".str_repeat('v', CourseUpload::CHUNK_SIZE);

        $this->uploadMaterial($module, 'Előadás.MP4', $mp4)->assertOk();

        $material = $module->materials()->sole();
        $this->assertSame(MaterialType::Video, $material->type);
        $this->assertSame(VideoStatus::Pending, $material->video_status);
        $this->assertStringEndsWith('/source.mp4', $material->path);
        $this->assertSame(strlen($mp4), $material->size);
        Queue::assertPushed(TranscodeVideo::class, fn ($job) => $job->material->is($material));
    }

    public function test_a_file_that_is_not_what_its_name_says_is_rejected(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create();

        $this->uploadMaterial($module, 'virus.pdf', 'MZ not a pdf')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A feltöltött fájl nem érvényes PDF-dokumentum.');

        $this->assertSame(0, $module->materials()->count());
        $this->assertSame(0, CourseUpload::query()->count());
    }

    public function test_only_pdf_and_video_files_can_be_uploaded_as_materials(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create();

        $this->postJson(route('manage.modules.material-uploads.store', $module), [
            'filename' => 'kurzus.zip', 'size' => 10, 'last_modified' => 1,
        ])->assertJsonValidationErrors('filename');
    }

    public function test_a_material_upload_resumes_only_in_its_own_module(): void
    {
        $this->superAdmin();
        [$first, $second] = Module::factory()->count(2)->create()->all();
        $file = ['filename' => 'a.pdf', 'size' => 100, 'last_modified' => 5];

        $one = $this->postJson(route('manage.modules.material-uploads.store', $first), $file)->json('id');
        $again = $this->postJson(route('manage.modules.material-uploads.store', $first), $file)->assertOk()->json('id');
        $other = $this->postJson(route('manage.modules.material-uploads.store', $second), $file)->assertCreated()->json('id');

        $this->assertSame($one, $again);
        $this->assertNotSame($one, $other);

        // A course import of a same-named file never picks up a material upload.
        $import = $this->postJson(route('manage.courses.uploads.store'), [
            'filename' => 'a.zip', 'size' => 100, 'last_modified' => 5, 'pass_score' => 60,
        ])->assertCreated()->json('id');
        $this->assertNotContains($import, [$one, $other]);
    }

    public function test_materials_are_renamed_reordered_and_deleted(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create();
        $first = Material::factory()->for($module)->create(['title' => 'Első', 'order' => 1]);
        $second = Material::factory()->for($module)->video()->create(['title' => 'Második', 'order' => 2]);
        $third = Material::factory()->for($module)->create(['title' => 'Harmadik', 'order' => 3]);
        Storage::disk('local')->put($second->path, 'video');
        Storage::disk('hls')->put($second->hls_directory.'/00000.ts', 'segment');

        $this->patch(route('manage.materials.update', $first), ['title' => 'Bevezető'])->assertSessionHasNoErrors();
        $this->assertSame('Bevezető', $first->fresh()->title);

        $this->put(route('manage.modules.materials.order', $module), [
            'material_ids' => [$third->id, $first->id, $second->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Harmadik', 'Bevezető', 'Második'], $module->materials()->pluck('title')->all());

        $this->delete(route('manage.materials.destroy', $first))->assertRedirect();
        $this->delete(route('manage.materials.destroy', $second))->assertRedirect();

        $this->assertModelMissing($second);
        Storage::disk('local')->assertMissing($second->path);
        Storage::disk('hls')->assertMissing($second->hls_directory.'/00000.ts');
        $this->assertSame(1, $third->fresh()->order);
    }

    // --- Tests ---------------------------------------------------------------------

    public function test_a_module_gets_one_test_with_editable_settings(): void
    {
        $this->superAdmin();
        $module = Module::factory()->create(['title' => 'Tűzvédelem']);

        $this->post(route('manage.modules.test.store', $module))->assertRedirect();
        $this->post(route('manage.modules.test.store', $module))->assertRedirect();

        $test = $module->test()->sole();
        $this->assertSame('Tűzvédelem – teszt', $test->title);
        $this->assertSame(60, $test->pass_score);

        $this->patch(route('manage.tests.update', $test), [
            'title' => 'Záróteszt',
            'pass_score' => 80,
            'time_limit_minutes' => 15,
            'description' => 'Figyelmesen olvassa el a kérdéseket.',
        ])->assertSessionHasNoErrors();

        $test->refresh();
        $this->assertSame(['Záróteszt', 80, 15], [$test->title, $test->pass_score, $test->time_limit_minutes]);

        $this->patch(route('manage.tests.update', $test), ['title' => 'X', 'pass_score' => 0])
            ->assertSessionHasErrors('pass_score');

        $this->delete(route('manage.tests.destroy', $test))->assertRedirect();
        $this->assertModelMissing($test);
    }
}
