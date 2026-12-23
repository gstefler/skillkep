<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AttemptController;
use App\Http\Controllers\Auth\CompanyLoginController;
use App\Http\Controllers\Billing;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DistributorController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LearnerController;
use App\Http\Controllers\Manage;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\PasswordResetController;
use Illuminate\Support\Facades\Route;

// Every page requires login: on a login address "/" goes to the dashboard,
// and the auth middleware sends guests on to the login page. The bare domain
// only shows a pointer to the company addresses (ADR-0006).
Route::get('/', HomeController::class)->name('home');

// Microsoft 365 / Google login of a company (ADR-0005). The callback is the
// one redirect URI registered with the providers, on the bare domain; the
// other two run on the company's subdomain.
Route::get('auth/{provider}/callback', [CompanyLoginController::class, 'callback'])
    ->whereIn('provider', ['microsoft', 'google'])
    ->name('company-login.callback');
Route::middleware('guest')->group(function () {
    Route::get('auth/redirect', [CompanyLoginController::class, 'redirect'])->name('company-login.redirect');
    Route::get('auth/complete', [CompanyLoginController::class, 'complete'])->name('company-login.complete');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Admins get stats here; learners are sent on to their course list.
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Learner: enrolled courses, their modules, materials and tests. Access
    // is checked by CoursePolicy::view (ADR-0007).
    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/{course:slug}', [CourseController::class, 'show'])->name('courses.show');
    Route::get('courses/{course:slug}/certificate', CertificateController::class)->name('courses.certificate');
    Route::get('courses/{course:slug}/modules/{module}', [ModuleController::class, 'show'])->name('courses.modules.show');

    Route::get('materials/{material}/pdf', [MaterialController::class, 'pdf'])->name('materials.pdf');
    Route::get('materials/{material}/playlist.m3u8', [MaterialController::class, 'playlist'])->name('materials.playlist');
    Route::get('materials/{material}/key', [MaterialController::class, 'key'])->name('materials.key');

    Route::post('tests/{test}/attempts', [AttemptController::class, 'store'])->name('attempts.store');
    Route::get('attempts/{attempt}', [AttemptController::class, 'show'])->name('attempts.show');
    Route::put('attempts/{attempt}/answers', [AttemptController::class, 'answer'])->name('attempts.answer');
    Route::post('attempts/{attempt}/finish', [AttemptController::class, 'finish'])->name('attempts.finish');
    Route::get('attempts/{attempt}/results', [AttemptController::class, 'results'])->name('attempts.results');

    // Every admin: the learners and courses within their reach (ADR-0008):
    // own company, own distributor's companies, or everything.
    Route::middleware('admin')->group(function () {
        Route::resource('learners', LearnerController::class)
            ->parameters(['learners' => 'user'])
            ->only(['index', 'create', 'store', 'show', 'destroy']);
        Route::post('users/{user}/password-reset', [PasswordResetController::class, 'store'])
            ->name('users.password-reset');

        // Courses: admins see the ones within their reach and enrol learners.
        Route::prefix('manage')->name('manage.')->group(function () {
            Route::get('courses', [Manage\CourseController::class, 'index'])->name('courses.index');
            Route::get('courses/{course}', [Manage\CourseController::class, 'show'])
                ->whereNumber('course')
                ->name('courses.show');
            Route::put('courses/{course}/learners', [Manage\CourseAccessController::class, 'learners'])
                ->name('courses.learners.update');
            Route::post('courses/{course}/learners/{user}', [Manage\CourseAccessController::class, 'enrol'])
                ->name('courses.learners.store');
            Route::delete('courses/{course}/learners/{user}', [Manage\CourseAccessController::class, 'unenrol'])
                ->name('courses.learners.destroy');
        });
    });

    // Superadmins and distributor admins: companies (a distributor admin
    // only the own ones), their admins, and passing courses on to them.
    Route::middleware('companies.manage')->group(function () {
        Route::resource('companies', CompanyController::class);
        Route::resource('admins', AdminUserController::class)
            ->parameters(['admins' => 'user'])
            ->only(['index', 'create', 'store', 'destroy']);
        Route::put('manage/courses/{course}/companies', [Manage\CourseAccessController::class, 'companies'])
            ->name('manage.courses.companies.update');

        // Billing reports and settlements (ADR-0010): read-only here, and
        // limited to the own companies for a distributor admin.
        Route::prefix('billing')->name('billing.')->group(function () {
            Route::get('reports', [Billing\ReportController::class, 'index'])->name('index');
            Route::get('reports/companies', [Billing\ReportController::class, 'companies'])->name('companies');
            Route::get('reports/items', [Billing\ReportController::class, 'items'])->name('items');
            Route::get('reports/export/{format}', [Billing\ReportController::class, 'export'])
                ->whereIn('format', ['xlsx', 'pdf'])
                ->name('export');
            Route::get('settlements', [Billing\SettlementController::class, 'index'])->name('settlements.index');
            Route::get('settlements/{settlement}', [Billing\SettlementController::class, 'show'])
                ->whereNumber('settlement')
                ->name('settlements.show');
            Route::get('settlements/{settlement}/export/{format}', [Billing\SettlementController::class, 'export'])
                ->whereIn('format', ['xlsx', 'pdf'])
                ->name('settlements.export');
        });
    });

    // Superadmin only: distributors, course upload, authoring and administration.
    Route::middleware('superadmin')->group(function () {
        Route::resource('distributors', DistributorController::class);

        // Prices, discounts, and closing and invoicing billing periods (ADR-0010).
        Route::prefix('billing')->name('billing.')->group(function () {
            Route::post('items/exclude', [Billing\ItemController::class, 'exclude'])->name('items.exclude');
            Route::post('items/restore', [Billing\ItemController::class, 'restore'])->name('items.restore');
            Route::get('settlements/create', [Billing\SettlementController::class, 'create'])->name('settlements.create');
            Route::post('settlements', [Billing\SettlementController::class, 'store'])->name('settlements.store');
            Route::put('settlements/{settlement}/invoice', [Billing\SettlementController::class, 'invoice'])->name('settlements.invoice');
            Route::delete('settlements/{settlement}', [Billing\SettlementController::class, 'destroy'])->name('settlements.destroy');
            Route::get('pricing', [Billing\PricingController::class, 'index'])->name('pricing.index');
            Route::put('pricing/prices', [Billing\PricingController::class, 'prices'])->name('pricing.prices');
            Route::put('pricing/settings', [Billing\PricingController::class, 'settings'])->name('pricing.settings');
            Route::get('pricing/discounts/{distributor}', [Billing\PricingController::class, 'editDiscounts'])->name('pricing.discounts.edit');
            Route::put('pricing/discounts/{distributor}', [Billing\PricingController::class, 'updateDiscounts'])->name('pricing.discounts.update');
        });

        Route::prefix('manage')->name('manage.')->group(function () {
            // Resumable chunked ZIP upload (JSON endpoints used by the upload page).
            Route::get('courses/upload', [Manage\CourseUploadController::class, 'create'])->name('courses.uploads.create');
            Route::post('course-uploads', [Manage\CourseUploadController::class, 'store'])->name('courses.uploads.store');
            Route::get('course-uploads/{upload}', [Manage\CourseUploadController::class, 'show'])->name('courses.uploads.show');
            Route::put('course-uploads/{upload}/chunks/{index}', [Manage\CourseUploadController::class, 'chunk'])
                ->whereNumber('index')
                ->name('courses.uploads.chunk');
            Route::post('course-uploads/{upload}/complete', [Manage\CourseUploadController::class, 'complete'])->name('courses.uploads.complete');
            Route::delete('course-uploads/{upload}', [Manage\CourseUploadController::class, 'destroy'])->name('courses.uploads.destroy');

            // Course authoring (ADR-0009). The controllers check CoursePolicy::create
            // and ::edit, so opening authoring up to other admins later means
            // widening those abilities and moving these routes.
            Route::get('courses/create', [Manage\CourseController::class, 'create'])->name('courses.create');
            Route::post('courses', [Manage\CourseController::class, 'store'])->name('courses.store');
            Route::get('courses/{course}/edit', [Manage\CourseController::class, 'edit'])->name('courses.edit');
            Route::patch('courses/{course}', [Manage\CourseController::class, 'update'])->name('courses.update');
            Route::post('courses/{course}/image', [Manage\CourseImageController::class, 'store'])->name('courses.image.store');
            Route::delete('courses/{course}/image', [Manage\CourseImageController::class, 'destroy'])->name('courses.image.destroy');
            Route::patch('courses/{course}/sequential-modules', [Manage\CourseController::class, 'sequentialModules'])
                ->name('courses.sequential-modules');

            Route::post('courses/{course}/modules', [Manage\ModuleController::class, 'store'])->name('courses.modules.store');
            Route::put('courses/{course}/module-order', [Manage\ModuleController::class, 'order'])->name('courses.modules.order');
            Route::get('modules/{module}/edit', [Manage\ModuleController::class, 'edit'])->name('modules.edit');
            Route::patch('modules/{module}', [Manage\ModuleController::class, 'update'])->name('modules.update');
            Route::delete('modules/{module}', [Manage\ModuleController::class, 'destroy'])->name('modules.destroy');

            Route::post('modules/{module}/material-uploads', [Manage\MaterialUploadController::class, 'store'])
                ->name('modules.material-uploads.store');
            Route::put('modules/{module}/material-order', [Manage\MaterialController::class, 'order'])
                ->name('modules.materials.order');
            Route::patch('materials/{material}', [Manage\MaterialController::class, 'update'])->name('materials.update');
            Route::delete('materials/{material}', [Manage\MaterialController::class, 'destroy'])->name('materials.destroy');
            Route::post('materials/{material}/transcode', [Manage\MaterialController::class, 'transcode'])
                ->name('materials.transcode');

            Route::post('modules/{module}/test', [Manage\TestController::class, 'store'])->name('modules.test.store');
            Route::post('modules/{module}/test-import', [Manage\TestImportController::class, 'store'])->name('modules.test-import.store');
            Route::patch('tests/{test}', [Manage\TestController::class, 'update'])->name('tests.update');
            Route::delete('tests/{test}', [Manage\TestController::class, 'destroy'])->name('tests.destroy');
            Route::post('tests/{test}/questions', [Manage\QuestionController::class, 'store'])->name('tests.questions.store');
            Route::put('tests/{test}/question-order', [Manage\QuestionController::class, 'order'])
                ->name('tests.questions.order');
            Route::put('questions/{question}', [Manage\QuestionController::class, 'update'])->name('questions.update');
            Route::delete('questions/{question}', [Manage\QuestionController::class, 'destroy'])->name('questions.destroy');

            // Publishing, deletion and catalogue placement stay with the superadmin.
            Route::delete('courses/{course}', [Manage\CourseController::class, 'destroy'])->name('courses.destroy');
            Route::patch('courses/{course}/publish', [Manage\CourseController::class, 'publish'])->name('courses.publish');
            Route::put('courses/{course}/distributors', [Manage\CourseAccessController::class, 'distributors'])
                ->name('courses.distributors.update');
        });
    });
});

require __DIR__.'/settings.php';
