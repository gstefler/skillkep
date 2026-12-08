<?php

namespace Tests\Feature\Courses;

use App\Enums\QuestionType;
use App\Models\Attempt;
use App\Models\Company;
use App\Models\Course;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ADR-0009: test questions are created and edited in the app. Options keep
 * their ids, and learners are graded against the edited question.
 */
class QuestionEditorTest extends TestCase
{
    use RefreshDatabase;

    private Test $test;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->test = Test::factory()->create();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function validQuestions(): array
    {
        return [
            'true / false' => [['type' => 'true_false', 'prompt' => 'A Föld gömbölyű.', 'points' => 1, 'correct_answer' => 'true']],
            'written' => [['type' => 'write', 'prompt' => 'Magyarország fővárosa?', 'points' => 2, 'correct_answer' => 'Budapest']],
            'one correct' => [['type' => 'select_one', 'prompt' => 'Melyik páros?', 'points' => 1, 'options' => [
                ['label' => '2', 'is_correct' => true],
                ['label' => '3', 'is_correct' => false],
            ]]],
            'several correct' => [['type' => 'select_multiple', 'prompt' => 'Melyek prímek?', 'points' => 3, 'options' => [
                ['label' => '2', 'is_correct' => true],
                ['label' => '3', 'is_correct' => true],
                ['label' => '4', 'is_correct' => false],
            ]]],
            'pairs' => [['type' => 'pair', 'prompt' => 'Párosítsa!', 'points' => 2, 'options' => [
                ['label' => 'Kutya', 'match' => 'ugat'],
                ['label' => 'Macska', 'match' => 'nyávog'],
            ]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('validQuestions')]
    public function test_every_question_type_can_be_created(array $payload): void
    {
        $this->post(route('manage.tests.questions.store', $this->test), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $question = $this->test->questions()->with('options')->sole();
        $this->assertSame($payload['type'], $question->type->value);
        $this->assertSame($payload['prompt'], $question->prompt);
        $this->assertSame($payload['points'], $question->points);
        $this->assertSame($payload['correct_answer'] ?? null, $question->correct_answer);
        $this->assertSame(
            array_column($payload['options'] ?? [], 'label'),
            $question->options->pluck('label')->all(),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQuestions(): array
    {
        $options = fn (array $correct) => array_map(
            fn (int $i, bool $isCorrect) => ['label' => "Válasz {$i}", 'is_correct' => $isCorrect],
            array_keys($correct),
            $correct,
        );

        return [
            'no prompt' => [['type' => 'true_false', 'prompt' => '', 'points' => 1, 'correct_answer' => 'true'], 'prompt'],
            'unknown type' => [['type' => 'essay', 'prompt' => 'X', 'points' => 1], 'type'],
            'zero points' => [['type' => 'true_false', 'prompt' => 'X', 'points' => 0, 'correct_answer' => 'true'], 'points'],
            'true / false without answer' => [['type' => 'true_false', 'prompt' => 'X', 'points' => 1, 'correct_answer' => 'maybe'], 'correct_answer'],
            'written without answer' => [['type' => 'write', 'prompt' => 'X', 'points' => 1, 'correct_answer' => ''], 'correct_answer'],
            'one option' => [['type' => 'select_one', 'prompt' => 'X', 'points' => 1, 'options' => $options([true])], 'options'],
            'two correct for one' => [['type' => 'select_one', 'prompt' => 'X', 'points' => 1, 'options' => $options([true, true])], 'options'],
            'none correct for one' => [['type' => 'select_one', 'prompt' => 'X', 'points' => 1, 'options' => $options([false, false])], 'options'],
            'none correct for several' => [['type' => 'select_multiple', 'prompt' => 'X', 'points' => 1, 'options' => $options([false, false])], 'options'],
            'empty option' => [['type' => 'select_one', 'prompt' => 'X', 'points' => 1, 'options' => [
                ['label' => 'A', 'is_correct' => true], ['label' => '', 'is_correct' => false],
            ]], 'options.1.label'],
            'duplicate options' => [['type' => 'select_multiple', 'prompt' => 'X', 'points' => 1, 'options' => [
                ['label' => 'A', 'is_correct' => true], ['label' => ' a ', 'is_correct' => false],
            ]], 'options'],
            'pair without match' => [['type' => 'pair', 'prompt' => 'X', 'points' => 1, 'options' => [
                ['label' => 'A', 'match' => '1'], ['label' => 'B', 'match' => ''],
            ]], 'options.1.match'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidQuestions')]
    public function test_an_incomplete_question_is_rejected(array $payload, string $field): void
    {
        $this->post(route('manage.tests.questions.store', $this->test), $payload)
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Question::query()->count());
    }

    public function test_editing_keeps_the_ids_of_the_options_it_keeps(): void
    {
        $question = Question::factory()->for($this->test)->create(['type' => QuestionType::SelectOne, 'correct_answer' => null]);
        $kept = QuestionOption::factory()->for($question)->create(['label' => 'Régi', 'is_correct' => true, 'order' => 1]);
        $dropped = QuestionOption::factory()->for($question)->create(['label' => 'Törlendő', 'order' => 2]);

        $this->put(route('manage.questions.update', $question), [
            'type' => 'select_one',
            'prompt' => 'Új kérdés',
            'points' => 2,
            'options' => [
                ['label' => 'Új', 'is_correct' => true],
                ['id' => $kept->id, 'label' => 'Régi, átírva', 'is_correct' => false],
            ],
        ])->assertSessionHasNoErrors();

        $options = $question->options()->get();
        $this->assertSame(['Új', 'Régi, átírva'], $options->pluck('label')->all());
        $this->assertSame($kept->id, $options[1]->id);
        $this->assertFalse($options[1]->is_correct);
        $this->assertTrue($options[0]->is_correct);
        $this->assertModelMissing($dropped);
        $this->assertSame('Új kérdés', $question->fresh()->prompt);
    }

    public function test_an_option_of_another_question_cannot_be_taken_over(): void
    {
        $question = Question::factory()->for($this->test)->create(['type' => QuestionType::SelectOne, 'correct_answer' => null]);
        $foreign = QuestionOption::factory()->create(['label' => 'Másé']);

        $this->put(route('manage.questions.update', $question), [
            'type' => 'select_one',
            'prompt' => 'X',
            'points' => 1,
            'options' => [
                ['id' => $foreign->id, 'label' => 'Enyém', 'is_correct' => true],
                ['label' => 'B', 'is_correct' => false],
            ],
        ])->assertSessionHasErrors('options');

        $this->assertSame('Másé', $foreign->fresh()->label);
    }

    public function test_switching_to_a_written_answer_drops_the_options(): void
    {
        $question = Question::factory()->for($this->test)->create(['type' => QuestionType::SelectOne, 'correct_answer' => null]);
        QuestionOption::factory()->for($question)->count(2)->create();

        $this->put(route('manage.questions.update', $question), [
            'type' => 'write',
            'prompt' => 'Írja be!',
            'points' => 1,
            'correct_answer' => 'válasz',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $question->options()->count());
        $this->assertSame('válasz', $question->fresh()->correct_answer);
    }

    public function test_questions_are_reordered_and_deleted_without_gaps(): void
    {
        [$a, $b, $c] = Question::factory()->for($this->test)->count(3)
            ->sequence(['order' => 1, 'prompt' => 'A'], ['order' => 2, 'prompt' => 'B'], ['order' => 3, 'prompt' => 'C'])
            ->create()->all();

        $this->put(route('manage.tests.questions.order', $this->test), ['question_ids' => [$c->id, $a->id, $b->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['C', 'A', 'B'], $this->test->questions()->pluck('prompt')->all());

        $this->delete(route('manage.questions.destroy', $a))->assertRedirect();
        $this->assertSame([1, 2], $this->test->questions()->pluck('order')->all());
    }

    public function test_the_module_editor_shows_the_correct_answers(): void
    {
        $question = Question::factory()->for($this->test)->create(['correct_answer' => 'false']);

        $this->get(route('manage.modules.edit', $this->test->module))
            ->assertInertia(fn ($page) => $page
                ->component('manage/modules/Edit')
                ->where('test.id', $this->test->id)
                ->where('test.questions.0.id', $question->id)
                ->where('test.questions.0.correct_answer', 'false'));
    }

    public function test_learners_are_graded_against_the_edited_question(): void
    {
        $learner = User::factory()->create(['company_id' => Company::factory()]);
        $course = Course::factory()->enrolling($learner)->create();
        $module = Module::factory()->for($course)->create();
        $test = Test::factory()->for($module)->create(['pass_score' => 100]);

        $this->post(route('manage.tests.questions.store', $test), [
            'type' => 'write', 'prompt' => 'Főváros?', 'points' => 1, 'correct_answer' => 'Bécs',
        ]);
        $question = $test->questions()->sole();
        $this->put(route('manage.questions.update', $question), [
            'type' => 'write', 'prompt' => 'Főváros?', 'points' => 1, 'correct_answer' => 'Budapest',
        ]);

        $this->actingAs($learner)->post(route('attempts.store', $test));
        $attempt = Attempt::query()->sole();
        $this->putJson(route('attempts.answer', $attempt), ['question_id' => $question->id, 'answer_value' => 'budapest'])->assertOk();
        $this->post(route('attempts.finish', $attempt));

        $this->assertTrue($attempt->fresh()->is_passed);
    }
}
