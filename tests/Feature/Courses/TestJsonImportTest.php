<?php

namespace Tests\Feature\Courses;

use App\Enums\QuestionType;
use App\Models\Course;
use App\Models\Module;
use App\Models\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Importing a module's test questions from JSON: superadmins only. */
class TestJsonImportTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        ['type' => 'select_one', 'prompt' => 'Mennyi 2 + 2?', 'options' => ['3', '4', '5'], 'answer' => '4', 'points' => 2],
        ['type' => 'select_multiple', 'question' => 'Melyik páros?', 'options' => ['1', '2', '4'], 'answer' => ['2', '4']],
        ['type' => 'true_false', 'prompt' => 'A Föld gömbölyű.', 'answer' => 'igaz'],
        ['type' => 'write', 'prompt' => 'Főváros?', 'answer' => 'Budapest'],
        ['type' => 'pair', 'prompt' => 'Párosítsa!', 'pairs' => [['key' => 'H2O', 'value' => 'víz'], ['key' => 'NaCl', 'value' => 'só']]],
    ];

    private function upload(Module $module, mixed $content, bool $replace = false): TestResponse
    {
        $json = is_string($content) ? $content : json_encode($content);

        return $this->post(route('manage.modules.test-import.store', $module), [
            'file' => UploadedFile::fake()->createWithContent('teszt.json', $json),
            'replace' => $replace,
        ]);
    }

    public function test_a_superadmin_imports_a_test_into_a_module_without_one(): void
    {
        $module = Module::factory()->for(Course::factory())->create();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->upload($module, self::VALID)->assertSessionHasNoErrors();

        $test = $module->fresh()->test;
        $this->assertSame(60, $test->pass_score);
        $questions = $test->questions()->with('options')->orderBy('order')->get();
        $this->assertSame([1, 2, 3, 4, 5], $questions->pluck('order')->all());
        $this->assertSame(QuestionType::SelectOne, $questions[0]->type);
        $this->assertSame(2, $questions[0]->points);
        $this->assertSame(['4'], $questions[0]->options->where('is_correct', true)->pluck('label')->values()->all());
        $this->assertSame(['2', '4'], $questions[1]->options->where('is_correct', true)->pluck('label')->values()->all());
        $this->assertSame('true', $questions[2]->correct_answer);
        $this->assertSame('víz', $questions[4]->options->firstWhere('label', 'H2O')->match);
    }

    public function test_questions_are_appended_or_replace_the_existing_ones(): void
    {
        $module = Module::factory()->for(Course::factory())->create();
        $test = Test::factory()->for($module)->create();
        $test->questions()->create(['type' => QuestionType::Write, 'prompt' => 'Régi', 'points' => 1, 'order' => 1, 'correct_answer' => 'x']);
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->upload($module, [self::VALID[3]])->assertSessionHasNoErrors();
        $this->assertSame(['Régi', 'Főváros?'], $test->questions()->orderBy('order')->pluck('prompt')->all());

        $this->upload($module, [self::VALID[2]], replace: true)->assertSessionHasNoErrors();
        $this->assertSame(['A Föld gömbölyű.'], $test->questions()->orderBy('order')->pluck('prompt')->all());
        $this->assertSame(1, $test->questions()->value('order'));
    }

    public function test_an_invalid_file_saves_nothing_and_lists_the_problems(): void
    {
        $module = Module::factory()->for(Course::factory())->create();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->upload($module, '{nem json')->assertSessionHasErrors('file');
        $this->upload($module, ['type' => 'write'])->assertSessionHasErrors('file');

        $this->upload($module, [
            self::VALID[0],
            ['type' => 'select_one', 'prompt' => 'X', 'options' => ['a', 'b'], 'answer' => 'c'],
            ['type' => 'esszé', 'prompt' => 'Y'],
        ])->assertSessionHasErrors(['file' => '2. kérdés: a helyes válasz („answer”) a válaszlehetőségek egyike legyen, szó szerint.']);

        $this->assertNull($module->fresh()->test);
    }

    public function test_only_superadmins_may_import(): void
    {
        $module = Module::factory()->for(Course::factory())->create();
        $this->actingAs(User::factory()->distributorAdmin()->create());

        $this->upload($module, self::VALID)->assertForbidden();
        $this->assertNull($module->fresh()->test);
    }

    public function test_the_module_editor_offers_the_import_to_superadmins(): void
    {
        $module = Module::factory()->for(Course::factory())->create();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get(route('manage.modules.edit', $module))
            ->assertInertia(fn ($page) => $page->where('canImportTests', true));
    }
}
