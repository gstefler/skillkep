<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\QuestionRequest;
use App\Models\Question;
use App\Models\Test;
use App\Services\CourseStructure;
use App\Services\QuestionWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A test's questions (ADR-0009). Submitted attempts keep the score they got;
 * a changed question only counts for attempts started afterwards.
 */
class QuestionController extends Controller
{
    use FlashesGeneratedPassword;

    public function store(QuestionRequest $request, Test $test, QuestionWriter $writer): RedirectResponse
    {
        Gate::authorize('edit', $test->module->course);

        $writer->save($test, null, $request->validated());

        $this->flashToast('A kérdés elkészült.');

        return back();
    }

    public function update(QuestionRequest $request, Question $question, QuestionWriter $writer): RedirectResponse
    {
        Gate::authorize('edit', $question->test->module->course);

        $writer->save($question->test, $question, $request->validated());

        $this->flashToast('A kérdés frissült.');

        return back();
    }

    /** Put the test's questions in a new order. */
    public function order(Request $request, Test $test, CourseStructure $structure): RedirectResponse
    {
        Gate::authorize('edit', $test->module->course);

        $data = $request->validate([
            'question_ids' => ['required', 'array'],
            'question_ids.*' => ['integer'],
        ]);

        $structure->reorder($test->questions(), $data['question_ids'], 'question_ids');

        return back();
    }

    public function destroy(Question $question, CourseStructure $structure): RedirectResponse
    {
        $test = $question->test;
        Gate::authorize('edit', $test->module->course);

        DB::transaction(function () use ($question, $test, $structure): void {
            $question->delete();
            $structure->compact($test->questions());
        });

        $this->flashToast('A kérdés törölve.');

        return back();
    }
}
