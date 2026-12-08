<?php

namespace App\Services;

use App\Enums\CourseUploadStatus;
use App\Enums\MaterialType;
use App\Enums\VideoStatus;
use App\Jobs\TranscodeVideo;
use App\Models\CourseUpload;
use App\Models\Material;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Turns a fully received material upload into a material at the end of its
 * module (ADR-0009). The file is moved, not copied, so even a multi-gigabyte
 * video is attached at once; a video's HLS transcoding is then queued.
 */
class MaterialUploadService
{
    public function attach(CourseUpload $upload): Material
    {
        $module = $upload->module;

        if ($module === null) {
            throw new RuntimeException('A modul időközben törlődött.');
        }

        $extension = pathinfo($upload->filename, PATHINFO_EXTENSION);
        $type = MaterialType::fromExtension($extension);
        $source = $upload->archivePath();

        clearstatcache(true, $source);

        if ($type === null || ! $this->hasExpectedSignature($source, $type) || filesize($source) !== $upload->size) {
            throw new RuntimeException($type === MaterialType::Pdf
                ? 'A feltöltött fájl nem érvényes PDF-dokumentum.'
                : 'A feltöltött fájl nem érvényes videó (MP4, M4V vagy MOV).');
        }

        $material = DB::transaction(function () use ($upload, $module, $type, $extension): Material {
            $material = $module->materials()->create([
                'title' => pathinfo($upload->filename, PATHINFO_FILENAME),
                'type' => $type,
                'path' => '',
                'size' => $upload->size,
                'order' => ((int) $module->materials()->max('order')) + 1,
                'video_status' => $type === MaterialType::Video ? VideoStatus::Pending : null,
            ]);

            $material->update(['path' => Material::storagePath($module->course_id, $material->id, $type, $extension)]);

            return $material;
        });

        $target = Storage::disk('local')->path($material->path);
        File::ensureDirectoryExists(dirname($target));

        if (! File::move($source, $target)) {
            $material->delete();

            throw new RuntimeException('A feltöltött fájl nem helyezhető el.');
        }

        $upload->forceFill([
            'status' => CourseUploadStatus::Completed,
            'stage' => null,
            'stage_progress' => 100,
            'material_id' => $material->id,
            'error' => null,
        ])->save();

        $upload->deleteFiles();

        if ($material->isVideo()) {
            TranscodeVideo::dispatch($material);
        }

        return $material;
    }

    /** PDFs start with "%PDF-"; MP4, M4V and MOV files have an "ftyp" box at byte 4. */
    private function hasExpectedSignature(string $path, MaterialType $type): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 12);
        fclose($handle);

        return match ($type) {
            MaterialType::Pdf => str_starts_with($head, '%PDF-'),
            MaterialType::Video => substr($head, 4, 4) === 'ftyp'
                || in_array(substr($head, 4, 4), ['moov', 'mdat', 'wide', 'free', 'skip'], true),
        };
    }
}
