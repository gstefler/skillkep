<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a course's structure consistent while it is edited (ADR-0009):
 * modules, materials and questions are numbered 1..n without gaps, and a
 * module's prerequisite is always an earlier module of the same course.
 */
class CourseStructure
{
    /**
     * Renumber the modules in their current order and fix the prerequisites:
     * a course with sequential modules chains every module to the previous
     * one; otherwise a prerequisite survives only if it is still earlier.
     */
    public function normalise(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $modules = $course->modules()->orderBy('order')->orderBy('id')->get();
            $earlier = [];
            $previous = null;

            foreach ($modules as $index => $module) {
                $prerequisite = $course->sequential_modules
                    ? $previous?->id
                    : (in_array($module->prerequisite_module_id, $earlier, true) ? $module->prerequisite_module_id : null);

                $module->forceFill([
                    'order' => $index + 1,
                    'prerequisite_module_id' => $prerequisite,
                ]);

                if ($module->isDirty()) {
                    $module->save();
                }

                $earlier[] = $module->id;
                $previous = $module;
            }
        });
    }

    /**
     * Put the course's modules in the given order.
     *
     * @param  array<mixed>  $moduleIds
     */
    public function reorderModules(Course $course, array $moduleIds): void
    {
        DB::transaction(function () use ($course, $moduleIds): void {
            $this->reorder($course->modules(), $moduleIds, 'module_ids');
            $this->normalise($course);
        });
    }

    /**
     * Append a module and fit it into the chain.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function appendModule(Course $course, array $attributes): Module
    {
        return DB::transaction(function () use ($course, $attributes): Module {
            $module = $course->modules()->create($attributes + [
                'order' => ((int) $course->modules()->max('order')) + 1,
            ]);

            $this->normalise($course);

            return $module->refresh();
        });
    }

    /**
     * Give the children of one parent the order of the ids. The ids must be
     * exactly the parent's children, so a stale page cannot drop or steal one.
     *
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $children
     * @param  array<mixed>  $ids
     */
    public function reorder(HasMany $children, array $ids, string $field): void
    {
        $ids = array_map(intval(...), $ids);
        $existing = $children->getQuery()->clone()->pluck('id')->map(intval(...))->all();

        $sortedIds = $ids;
        sort($sortedIds);
        sort($existing);

        if ($sortedIds !== $existing) {
            throw ValidationException::withMessages([
                $field => 'A lista időközben megváltozott. Töltse újra az oldalt, és próbálja újra.',
            ]);
        }

        DB::transaction(function () use ($children, $ids): void {
            foreach ($ids as $index => $id) {
                $children->getRelated()->newQuery()->whereKey($id)->update(['order' => $index + 1]);
            }
        });
    }

    /**
     * Close the gaps in a parent's children after one was removed.
     *
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $children
     */
    public function compact(HasMany $children): void
    {
        $this->reorder($children, $children->getQuery()->clone()->reorder()->orderBy('order')->orderBy('id')->pluck('id')->all(), 'order');
    }
}
