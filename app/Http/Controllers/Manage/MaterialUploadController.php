<?php

namespace App\Http\Controllers\Manage;

use App\Enums\CourseUploadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\StartMaterialUploadRequest;
use App\Models\CourseUpload;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;

/**
 * Starts (or resumes) the chunked upload of one material file into a module
 * (ADR-0009). The chunks, completion and discarding go through the shared
 * CourseUploadController endpoints.
 */
class MaterialUploadController extends Controller
{
    public function store(StartMaterialUploadRequest $request, Module $module): JsonResponse
    {
        Gate::authorize('edit', $module->course);

        $user = $request->user();
        $data = $request->validated();

        $fingerprint = CourseUpload::fingerprintFor($user, $data['filename'], (int) $data['size'], (int) $data['last_modified']);

        $upload = CourseUpload::query()
            ->whereBelongsTo($user)
            ->whereBelongsTo($module)
            ->where('fingerprint', $fingerprint)
            ->where('status', CourseUploadStatus::Uploading)
            ->latest()
            ->first();

        if ($upload !== null) {
            return response()->json(CourseUploadController::payload($upload));
        }

        $upload = CourseUpload::query()->create([
            'user_id' => $user->getKey(),
            'module_id' => $module->getKey(),
            'fingerprint' => $fingerprint,
            'filename' => $data['filename'],
            'size' => $data['size'],
            'chunk_size' => CourseUpload::CHUNK_SIZE,
            'total_chunks' => (int) ceil($data['size'] / CourseUpload::CHUNK_SIZE),
            'status' => CourseUploadStatus::Uploading,
        ]);

        File::ensureDirectoryExists($upload->directory().'/chunks');

        return response()->json(CourseUploadController::payload($upload), 201);
    }
}
