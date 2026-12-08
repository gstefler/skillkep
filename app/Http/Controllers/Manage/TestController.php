<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Test;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A module's test (ADR-0009): at most one per module. Its questions are
 * edited through QuestionController.
 */
class TestController extends Controller
{
    use FlashesGeneratedPassword;

    public function store(Module $module): RedirectResponse
    {
        Gate::authorize('edit', $module->course);

        if ($module->test()->exists()) {
            $this->flashToast('Ennek a modulnak már van tesztje.', 'info');

            return back();
        }

        $module->test()->create([
            'title' => $module->title.' – teszt',
            'pass_score' => 60,
        ]);

        $this->flashToast('A teszt elkészült. Vegye fel a kérdéseit.');

        return back();
    }

    public function update(Request $request, Test $test): RedirectResponse
    {
        Gate::authorize('edit', $test->module->course);

        $test->update($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'pass_score' => ['required', 'integer', 'min:1', 'max:100'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
        ]));

        $this->flashToast('A teszt beállításai frissültek.');

        return back();
    }

    /** Delete the test with its questions and every attempt at it. */
    public function destroy(Test $test): RedirectResponse
    {
        Gate::authorize('edit', $test->module->course);

        $test->delete();

        $this->flashToast('A teszt törölve.');

        return back();
    }
}
