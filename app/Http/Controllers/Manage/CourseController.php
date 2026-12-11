<?php

namespace App\Http\Controllers\Manage;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\Material;
use App\Models\Module;
use App\Models\User;
use App\Services\CourseStructure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Course management (ADR-0007, ADR-0008). Superadmins see and administer
 * every course; distributor admins see their catalogue, pass it on to their
 * companies and enrol their learners; company admins see the courses
 * available to their company and enrol its learners. Creating a course from
 * scratch and editing its content: ADR-0009.
 */
class CourseController extends Controller
{
    use FlashesGeneratedPassword;

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $courses = Course::query()
            ->manageableBy($actor)
            ->withCount(['modules', 'distributors'])
            ->withCount(['companies' => fn (Builder $query) => $actor->isSuperAdmin()
                ? $query
                : $query->whereIn('companies.id', Company::query()->manageableBy($actor)->select('id'))])
            ->withCount(['learners' => fn (Builder $query) => $actor->isSuperAdmin()
                ? $query
                : $query->whereIn('users.id', User::query()->manageableLearnersFor($actor)->select('id'))])
            ->latest()
            ->paginate(20)
            ->through(fn (Course $course) => [
                'id' => $course->id,
                'title' => $course->title,
                'is_published' => $course->is_published,
                'modules_count' => $course->modules_count,
                'distributors_count' => $course->distributors_count,
                'companies_count' => $course->companies_count,
                'learners_count' => $course->learners_count,
                'created_at' => $course->created_at?->format('Y. m. d.'),
            ]);

        return Inertia::render('manage/courses/Index', [
            'courses' => $courses,
            'canCreate' => $actor->can('create', Course::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Course::class);

        return Inertia::render('manage/courses/Create');
    }

    /** Start an empty draft course; its content is built in the editor. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Course::class);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sequential_modules' => ['boolean'],
        ]);

        $course = Course::query()->create([
            'title' => $data['title'],
            'slug' => Course::uniqueSlug($data['title']),
            'description' => $data['description'] ?? null,
            'is_published' => false,
            'sequential_modules' => $request->boolean('sequential_modules'),
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->flashToast('A kurzus elkészült. Vegye fel a moduljait.');

        return to_route('manage.courses.edit', $course);
    }

    /** The content editor: course data and the module outline. */
    public function edit(Request $request, Course $course): Response
    {
        Gate::authorize('edit', $course);

        $course->load([
            'modules' => fn ($query) => $query->withCount('materials'),
            'modules.prerequisite:id,title',
            'modules.test' => fn ($query) => $query->withCount('questions'),
        ]);

        return Inertia::render('manage/courses/Edit', [
            'course' => [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'description' => $course->description,
                'image_url' => $course->imageUrl(),
                'is_published' => $course->is_published,
                'sequential_modules' => $course->sequential_modules,
            ],
            'modules' => $course->modules->map(fn (Module $module) => [
                'id' => $module->id,
                'title' => $module->title,
                'description' => $module->description,
                'prerequisite' => $module->prerequisite?->title,
                'materials_count' => $module->materials_count,
                'test' => $module->test ? [
                    'questions_count' => $module->test->questions_count,
                    'pass_score' => $module->test->pass_score,
                ] : null,
            ]),
            'learnersCount' => $course->learners()->count(),
            'canPreview' => $request->user()->can('view', $course),
        ]);
    }

    public function show(Request $request, Course $course): Response
    {
        Gate::authorize('manage', $course);

        $actor = $request->user();
        $course->load(['modules.materials', 'modules.test' => fn ($q) => $q->withCount('questions'), 'modules.prerequisite:id,title']);
        $enrolledIds = $course->learners()->pluck('users.id')->all();

        $learners = $course->enrollableLearnersFor($actor)
            ->with('company:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $learner) => [
                'id' => $learner->id,
                'name' => $learner->name,
                'email' => $learner->email,
                'company' => $learner->company?->only(['id', 'name']),
                'enrolled' => in_array($learner->id, $enrolledIds, true),
            ]);

        return Inertia::render('manage/courses/Show', [
            'course' => [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'description' => $course->description,
                'is_published' => $course->is_published,
                'sequential_modules' => $course->sequential_modules,
                'created_at' => $course->created_at?->format('Y. m. d.'),
            ],
            'modules' => $course->modules->map(fn (Module $module) => [
                'id' => $module->id,
                'title' => $module->title,
                'prerequisite' => $module->prerequisite?->title,
                'test' => $module->test ? [
                    'questions_count' => $module->test->questions_count,
                    'pass_score' => $module->test->pass_score,
                ] : null,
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
            ]),
            'distributors' => $actor->isSuperAdmin() ? $this->distributorOptions($course) : [],
            'companies' => $actor->can('assignCompanies', $course) ? $this->companyOptions($course, $actor) : [],
            'learners' => $learners,
            'canAdminister' => $actor->can('administer', $course),
            'canEdit' => $actor->can('edit', $course),
            'canAssignCompanies' => $actor->can('assignCompanies', $course),
            'canPreview' => $actor->can('view', $course),
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('edit', $course);

        $course->update($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]));

        $this->flashToast('A kurzus adatai frissültek.');

        return back();
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('administer', $course);

        $course->deleteFiles();
        $course->delete();

        $this->flashToast("{$course->title} törölve.");

        return to_route('manage.courses.index');
    }

    public function publish(Course $course): RedirectResponse
    {
        Gate::authorize('administer', $course);

        if (! $course->is_published && ! $course->modules()->exists()) {
            $this->flashToast('Üres kurzus nem tehető közzé. Előbb vegyen fel legalább egy modult.', 'error');

            return back();
        }

        $course->update(['is_published' => ! $course->is_published]);

        $this->flashToast($course->is_published
            ? 'A kurzus közzétéve: a beiratkozott tanulók már látják.'
            : 'A kurzus visszavonva: a tanulók nem látják.');

        return back();
    }

    /** Chain the modules (each needs the previous module's test) or unlock them all. */
    public function sequentialModules(Course $course, CourseStructure $structure): RedirectResponse
    {
        Gate::authorize('edit', $course);

        $enable = ! $course->sequential_modules;

        DB::transaction(function () use ($course, $enable, $structure): void {
            $course->update(['sequential_modules' => $enable]);

            if (! $enable) {
                $course->modules()->update(['prerequisite_module_id' => null]);
            }

            $structure->normalise($course);
        });

        $this->flashToast($enable
            ? 'A modulok mostantól sorrendben nyílnak meg.'
            : 'A modulok mostantól tetszőleges sorrendben elérhetők.');

        return back();
    }

    /**
     * @return Collection<int, array{id: int, name: string, companies_count: int, assigned_companies_count: int, assigned: bool}>
     */
    private function distributorOptions(Course $course): Collection
    {
        $assignedIds = $course->distributors()->pluck('distributors.id')->all();
        $assignedCompaniesPerDistributor = $course->companies()
            ->selectRaw('companies.distributor_id, count(*) as aggregate')
            ->groupBy('companies.distributor_id')
            ->pluck('aggregate', 'companies.distributor_id');

        return Distributor::query()
            ->withCount('companies')
            ->orderBy('name')
            ->get()
            ->map(fn (Distributor $distributor) => [
                'id' => $distributor->id,
                'name' => $distributor->name,
                'companies_count' => $distributor->companies_count,
                'assigned_companies_count' => (int) ($assignedCompaniesPerDistributor[$distributor->id] ?? 0),
                'assigned' => in_array($distributor->id, $assignedIds, true),
            ]);
    }

    /**
     * Companies the actor may make the course available to, grouped on the
     * page by distributor.
     *
     * @return Collection<int, array{id: int, name: string, distributor: array{id: int, name: string}, learners_count: int, enrolled_count: int, assigned: bool}>
     */
    private function companyOptions(Course $course, User $actor): Collection
    {
        $assignedIds = $course->companies()->pluck('companies.id')->all();
        $enrolledPerCompany = $course->learners()
            ->selectRaw('users.company_id, count(*) as aggregate')
            ->groupBy('users.company_id')
            ->pluck('aggregate', 'users.company_id');

        return $course->assignableCompaniesFor($actor)
            ->with('distributor:id,name')
            ->withCount(['users as learners_count' => fn (Builder $q) => $q->where('role', UserRole::Learner)])
            ->orderBy('name')
            ->get()
            ->map(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'distributor' => $company->distributor->only(['id', 'name']),
                'learners_count' => $company->learners_count,
                'enrolled_count' => (int) ($enrolledPerCompany[$company->id] ?? 0),
                'assigned' => in_array($company->id, $assignedIds, true),
            ]);
    }
}
