<?php

namespace App\Http\Controllers\Manage;

use App\Enums\VideoStatus;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Jobs\TranscodeVideo;
use App\Models\Material;
use App\Models\Module;
use App\Services\CourseStructure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Editing a module's materials (ADR-0009). New ones arrive through the
 * chunked upload (MaterialUploadController); here they are renamed,
 * reordered, deleted, or their video transcoded again.
 */
class MaterialController extends Controller
{
    use FlashesGeneratedPassword;

    public function update(Request $request, Material $material): RedirectResponse
    {
        Gate::authorize('edit', $material->module->course);

        $material->update($request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]));

        $this->flashToast('A tananyag neve frissült.');

        return back();
    }

    /** Put the module's materials in a new order. */
    public function order(Request $request, Module $module, CourseStructure $structure): RedirectResponse
    {
        Gate::authorize('edit', $module->course);

        $data = $request->validate([
            'material_ids' => ['required', 'array'],
            'material_ids.*' => ['integer'],
        ]);

        $structure->reorder($module->materials(), $data['material_ids'], 'material_ids');

        return back();
    }

    public function destroy(Material $material, CourseStructure $structure): RedirectResponse
    {
        $module = $material->module;
        Gate::authorize('edit', $module->course);

        DB::transaction(function () use ($material, $module, $structure): void {
            $material->delete();
            $structure->compact($module->materials());
        });

        // A transcoding still running notices the missing row and cleans up after itself.
        $material->deleteFiles();

        $this->flashToast("{$material->title} törölve.");

        return back();
    }

    /** Queue the HLS transcoding of a video again, e.g. after a failure. */
    public function transcode(Material $material): RedirectResponse
    {
        Gate::authorize('edit', $material->module->course);
        abort_unless($material->isVideo(), 404);

        if ($material->video_status === VideoStatus::Processing) {
            $this->flashToast('A videó feldolgozása már folyamatban van.', 'info');

            return back();
        }

        $material->update(['video_status' => VideoStatus::Pending, 'video_error' => null]);
        TranscodeVideo::dispatch($material);

        $this->flashToast("{$material->title}: a videó feldolgozása újraindult.");

        return back();
    }
}
