<?php

namespace App\Http\Controllers\Manage;

use App\Enums\CourseUploadStatus;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseUpload;
use App\Models\Material;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Services\CourseStructure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editing a course's modules (ADR-0009): add, edit, reorder and delete them.
 * The module editor page also holds its materials and its test.
 */
class ModuleController extends Controller
{
    use FlashesGeneratedPassword;

    public function __construct(private readonly CourseStructure $structure) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('edit', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $module = $this->structure->appendModule($course, $data);

        $this->flashToast("{$module->title}: a modul elkészült. Töltse fel a tananyagait.");

        return to_route('manage.modules.edit', $module);
    }

    public function edit(Request $request, Module $module): Response
    {
        $course = $module->course;
        Gate::authorize('edit', $course);

        $course->load('modules:id,course_id,title,order');
        $module->load([
            'materials',
            'test' => fn ($query) => $query->withCount('attempts'),
            'test.questions.options',
        ]);

        $position = $course->modules->search(fn (Module $m) => $m->id === $module->id);
        $position = $position === false ? 0 : $position;
        $previous = $course->modules->get($position - 1);
        $next = $course->modules->get($position + 1);

        $unfinishedUploads = CourseUpload::query()
            ->whereBelongsTo($request->user())
            ->whereBelongsTo($module)
            ->where('status', CourseUploadStatus::Uploading)
            ->latest('updated_at')
            ->get()
            ->map(fn (CourseUpload $upload) => [
                'id' => $upload->id,
                'filename' => $upload->filename,
                'size' => $upload->size,
                'received_percent' => $upload->total_chunks > 0
                    ? intdiv(count($upload->receivedChunks()) * 100, $upload->total_chunks)
                    : 0,
            ]);

        return Inertia::render('manage/modules/Edit', [
            'course' => [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'is_published' => $course->is_published,
                'sequential_modules' => $course->sequential_modules,
            ],
            'module' => [
                'id' => $module->id,
                'title' => $module->title,
                'description' => $module->description,
                'prerequisite_module_id' => $module->prerequisite_module_id,
                'position' => $position + 1,
            ],
            'modulesCount' => $course->modules->count(),
            'previousModule' => $previous?->only(['id', 'title']),
            'nextModule' => $next?->only(['id', 'title']),
            // Only an earlier module can be the prerequisite.
            'prerequisiteOptions' => $course->modules->take($position)->map->only(['id', 'title'])->values(),
            'materials' => $module->materials->map(fn (Material $material) => [
                'id' => $material->id,
                'title' => $material->title,
                'type' => $material->type->value,
                'size' => $material->size,
                'video_status' => $material->video_status?->value,
                'video_status_label' => $material->video_status?->label(),
                'video_error' => $material->video_error,
                'duration_seconds' => $material->duration_seconds,
            ]),
            'unfinishedUploads' => $unfinishedUploads,
            'chunkSize' => CourseUpload::CHUNK_SIZE,
            'maxSize' => CourseUpload::MAX_SIZE,
            'canImportTests' => $request->user()->can('importTests', $course),
            'test' => $module->test ? [
                'id' => $module->test->id,
                'title' => $module->test->title,
                'description' => $module->test->description,
                'pass_score' => $module->test->pass_score,
                'time_limit_minutes' => $module->test->time_limit_minutes,
                'attempts_count' => $module->test->attempts_count,
                // The editor needs the correct answers, which the model hides from learners.
                'questions' => $module->test->questions->map(fn (Question $question) => [
                    'id' => $question->id,
                    'type' => $question->type->value,
                    'prompt' => $question->prompt,
                    'points' => $question->points,
                    'correct_answer' => $question->correct_answer,
                    'options' => $question->options->map(fn (QuestionOption $option) => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'match' => $option->match,
                        'is_correct' => $option->is_correct,
                    ]),
                ]),
            ] : null,
        ]);
    }

    public function update(Request $request, Module $module): RedirectResponse
    {
        $course = $module->course;
        Gate::authorize('edit', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'prerequisite_module_id' => [
                'nullable',
                'integer',
                Rule::exists('modules', 'id')
                    ->where('course_id', $course->id)
                    ->where(fn ($query) => $query->where('order', '<', $module->order)),
            ],
        ]);

        DB::transaction(function () use ($module, $course, $data): void {
            $module->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                // A course with sequential modules chains them itself.
                'prerequisite_module_id' => $course->sequential_modules
                    ? $module->prerequisite_module_id
                    : ($data['prerequisite_module_id'] ?? null),
            ]);

            $this->structure->normalise($course);
        });

        $this->flashToast('A modul adatai frissültek.');

        return back();
    }

    /** Put the course's modules in a new order. */
    public function order(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('edit', $course);

        $data = $request->validate([
            'module_ids' => ['required', 'array'],
            'module_ids.*' => ['integer'],
        ]);

        $this->structure->reorderModules($course, $data['module_ids']);

        return back();
    }

    /** Delete the module with its materials, test, and the learners' attempts at that test. */
    public function destroy(Module $module): RedirectResponse
    {
        $course = $module->course;
        Gate::authorize('edit', $course);

        $materials = $module->materials()->get();
        $uploads = CourseUpload::query()->whereBelongsTo($module)->get();

        DB::transaction(function () use ($module, $course): void {
            // Modules that required this one would otherwise silently open up
            // (nullOnDelete); hand them this module's own prerequisite instead.
            $course->modules()
                ->where('prerequisite_module_id', $module->id)
                ->update(['prerequisite_module_id' => $module->prerequisite_module_id]);

            $module->delete();

            $this->structure->normalise($course);
        });

        // Files go only once the rows are gone for good.
        $materials->each(fn (Material $material) => $material->deleteFiles());
        $uploads->each(fn (CourseUpload $upload) => $upload->deleteFiles());

        $this->flashToast("{$module->title} törölve.");

        return to_route('manage.courses.edit', $course);
    }
}
