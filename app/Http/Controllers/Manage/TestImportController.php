<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Services\TestJsonImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Imports a module's test questions from a JSON file (format in
 * TestJsonImporter). Superadmins only (CoursePolicy::importTests). The file
 * is checked as a whole first; nothing is saved if any question is wrong.
 */
class TestImportController extends Controller
{
    use FlashesGeneratedPassword;

    public function store(Request $request, Module $module, TestJsonImporter $importer): RedirectResponse
    {
        Gate::authorize('importTests', $module->course);

        $request->validate([
            'file' => ['required', 'file', 'max:1024', 'mimetypes:application/json,text/plain'],
            'replace' => ['boolean'],
        ], [], ['file' => 'JSON-fájl']);

        $items = json_decode((string) $request->file('file')->get(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages(['file' => 'A fájl nem érvényes JSON: '.json_last_error_msg().'.']);
        }

        $errors = $importer->validate($items);
        if ($errors !== []) {
            $shown = array_slice($errors, 0, 10);
            if (count($errors) > 10) {
                $shown[] = 'és még '.(count($errors) - 10).' hiba.';
            }

            throw ValidationException::withMessages(['file' => $shown]);
        }

        $replace = $request->boolean('replace');

        $added = DB::transaction(function () use ($module, $importer, $items, $replace): int {
            $test = $module->test()->firstOrCreate([], [
                'title' => $module->title.' – teszt',
                'pass_score' => 60,
            ]);

            if ($replace) {
                $test->questions()->delete();
            }

            return $importer->import($test, $items);
        });

        $this->flashToast($replace
            ? "{$added} kérdés importálva; a korábbi kérdések törölve."
            : "{$added} kérdés importálva.");

        return back();
    }
}
