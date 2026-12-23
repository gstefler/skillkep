<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\Certificates\Certificate;
use App\Services\Certificates\CertificatePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The learner's own certificate of a completed course (ADR-0011). */
class CertificateController extends Controller
{
    public function __invoke(Request $request, Course $course, CertificatePdf $pdf): Response
    {
        Gate::authorize('view', $course);

        $certificate = Certificate::for($course, $request->user());
        abort_if($certificate === null, 404);

        return response($pdf->render($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"tanusitvany-{$course->slug}.pdf\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
