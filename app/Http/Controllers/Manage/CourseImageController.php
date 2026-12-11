<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * A course's cover image, shown on its card. Without one the card shows a
 * placeholder. Stored on the `public` disk: a cover is not course content.
 */
class CourseImageController extends Controller
{
    use FlashesGeneratedPassword;

    public function store(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('edit', $course);

        $request->validate([
            'image' => [
                'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120',
                'dimensions:min_width=320,min_height=180',
            ],
        ], [
            'image.dimensions' => 'A kép legalább 320 × 180 képpont legyen.',
        ], [
            'image' => 'borítókép',
        ]);

        $previous = $course->image_path;
        $course->update(['image_path' => $request->file('image')->store('course-images', 'public')]);

        if ($previous !== null) {
            Storage::disk('public')->delete($previous);
        }

        $this->flashToast('A borítókép frissült.');

        return back();
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('edit', $course);

        if ($course->image_path !== null) {
            Storage::disk('public')->delete($course->image_path);
            $course->update(['image_path' => null]);
        }

        $this->flashToast('A borítókép törölve.');

        return back();
    }
}
