<?php

namespace Tests\Feature\Certificates;

use App\Models\Attempt;
use App\Models\Company;
use App\Models\Course;
use App\Models\Module;
use App\Models\Test;
use App\Models\User;
use App\Services\Certificates\Certificate;
use App\Services\Certificates\CertificatePdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $learner;

    private Course $course;

    /** @var list<Test> */
    private array $tests;

    protected function setUp(): void
    {
        parent::setUp();

        $this->learner = User::factory()->learner(Company::factory()->create())->create();
        $this->course = Course::factory()->enrolling($this->learner)->create();
        $this->tests = array_map(
            fn (int $order) => Test::factory()->for(Module::factory()->for($this->course)->create(['order' => $order]))->create(),
            [1, 2],
        );
        // A closing module without a test does not take over the final exam's role.
        Module::factory()->for($this->course)->create(['order' => 3]);
    }

    private function attempt(Test $test, int $score, string $submittedAt, bool $passed = true): void
    {
        Attempt::factory()->create([
            'user_id' => $this->learner->id, 'test_id' => $test->id, 'submitted_at' => $submittedAt, 'score' => $score, 'is_passed' => $passed,
        ]);
    }

    private function complete(): void
    {
        $this->attempt($this->tests[0], 100, '2026-12-01 10:00:00');
        $this->attempt($this->tests[1], 94, '2026-12-02 10:00:00');
    }

    public function test_a_learner_downloads_the_certificate_of_a_completed_course(): void
    {
        $this->complete();

        $response = $this->actingAs($this->learner)->get(route('courses.certificate', $this->course))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("tanusitvany-{$this->course->slug}.pdf");

        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->get(route('courses.show', $this->course))->assertInertia(fn ($page) => $page->where('progress.certificate', true));
    }

    public function test_there_is_no_certificate_before_every_test_is_passed(): void
    {
        $this->attempt($this->tests[0], 100, '2026-12-01 10:00:00');
        $this->attempt($this->tests[1], 40, '2026-12-02 10:00:00', passed: false);

        $this->actingAs($this->learner)->get(route('courses.certificate', $this->course))->assertNotFound();
        $this->get(route('courses.show', $this->course))->assertInertia(fn ($page) => $page->where('progress.certificate', false));
    }

    public function test_the_results_page_offers_the_certificate_once_the_course_is_completed(): void
    {
        $this->attempt($this->tests[0], 100, '2026-12-01 10:00:00');
        $first = Attempt::query()->sole();

        $this->actingAs($this->learner)->get(route('attempts.results', $first))->assertInertia(fn ($page) => $page->where('certificate', false));

        $this->attempt($this->tests[1], 94, '2026-12-02 10:00:00');
        $this->get(route('attempts.results', $first))->assertInertia(fn ($page) => $page->where('certificate', true));
    }

    public function test_only_enrolled_learners_get_a_certificate(): void
    {
        $this->complete();
        $colleague = User::factory()->learner($this->learner->company)->create();
        $admin = User::factory()->companyAdmin($this->learner->company)->create();

        $this->actingAs($colleague)->get(route('courses.certificate', $this->course))->assertForbidden();
        $this->actingAs($admin)->get(route('courses.certificate', $this->course))->assertNotFound();

        $this->course->learners()->detach($this->learner);
        $this->actingAs($this->learner)->get(route('courses.certificate', $this->course))->assertForbidden();
    }

    public function test_it_states_the_best_final_exam_result_and_the_day_the_course_was_completed(): void
    {
        $this->attempt($this->tests[1], 80, '2026-12-01 10:00:00');
        // 23:30 UTC is already the next day in Budapest.
        $this->attempt($this->tests[0], 70, '2026-12-03 23:30:00');
        // Later attempts can improve the result, but do not move the date.
        $this->attempt($this->tests[1], 95, '2026-12-10 10:00:00');
        $this->attempt($this->tests[1], 20, '2026-12-11 10:00:00', passed: false);

        $certificate = Certificate::for($this->course, $this->learner);

        $this->assertNotNull($certificate);
        $this->assertSame('2026. 12. 04.', $certificate->completedAt->format('Y. m. d.'));
        $this->assertSame(95, $certificate->score);
        $this->assertSame($this->learner->name, $certificate->learner);
        $this->assertSame($this->course->title, $certificate->course);
        $this->assertSame($this->learner->company->distributor->name, $certificate->distributor);
    }

    /** @return array<string, array{string}> */
    public static function names(): array
    {
        return [
            'short' => ['Minta Anna'],
            'long, with ő and ű' => [str_repeat('Árvíztűrő Tükörfúrógépné ', 10)],
            'one endless word' => [str_repeat('Őű', 127)],
            'markup' => ['<b>Kiss</b> & "Társa"'],
            'other alphabet' => ['Иван Петров'],
        ];
    }

    #[DataProvider('names')]
    public function test_any_name_fits_on_one_page(string $name): void
    {
        $pdf = app(CertificatePdf::class)->render(new Certificate($name, $name, $name, CarbonImmutable::now(), 100));

        $this->assertSame(1, preg_match_all('#/Type /Page\b#', $pdf));
    }
}
