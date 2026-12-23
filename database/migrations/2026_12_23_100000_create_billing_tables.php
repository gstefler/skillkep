<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Distributor billing (ADR-0010): list prices, distributor discounts, a
 * ledger with one item per learner and course, and the settlements that
 * close items. Amounts are whole forints, net.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->unsignedInteger('price_net')->nullable();
        });

        Schema::table('distributors', function (Blueprint $table): void {
            $table->decimal('discount_percent', 5, 2)->default(0);
        });

        Schema::create('distributor_course_discounts', function (Blueprint $table): void {
            $table->foreignId('distributor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->decimal('discount_percent', 5, 2);
            $table->timestamps();

            $table->primary(['distributor_id', 'course_id']);
        });

        // One row: the settings of the operator.
        Schema::create('billing_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('billable_on', 20)->default('enrolment');
            $table->unsignedTinyInteger('vat_percent')->default(27);
            $table->timestamps();
        });

        Schema::create('billing_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained()->restrictOnDelete();
            $table->string('distributor_name');
            $table->string('distributor_vat_id')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('billable_on', 20);
            $table->unsignedTinyInteger('vat_percent');
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->string('invoice_number', 100)->nullable();
            $table->date('invoiced_on')->nullable();
            $table->timestamps();

            $table->index(['distributor_id', 'period_end']);
        });

        Schema::create('billing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Names as billed; they outlive the deleted company, course or learner.
            $table->string('company_name');
            $table->string('course_title');
            $table->string('learner_name');
            $table->string('learner_email');
            // What happened with the training; the settings pick which one makes it billable.
            $table->timestamp('enrolled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('unenrolled_at')->nullable();
            // Taken out of billing by a superadmin (mistake, test user).
            $table->timestamp('excluded_at')->nullable();
            $table->foreignId('excluded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('exclusion_reason')->nullable();
            // Set when the item is settled, and never recalculated afterwards.
            $table->foreignId('settlement_id')->nullable()->constrained('billing_settlements')->restrictOnDelete();
            $table->timestamp('billable_at')->nullable();
            $table->unsignedInteger('list_price_net')->nullable();
            $table->decimal('discount_percent', 5, 2)->nullable();
            $table->unsignedInteger('price_net')->nullable();
            $table->timestamps();

            // A learner is billed once per course, however often they are enrolled.
            $table->unique(['user_id', 'course_id']);
            $table->index(['distributor_id', 'settlement_id']);
            $table->index('company_id');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_items');
        Schema::dropIfExists('billing_settlements');
        Schema::dropIfExists('billing_settings');
        Schema::dropIfExists('distributor_course_discounts');
        Schema::table('distributors', fn (Blueprint $table) => $table->dropColumn('discount_percent'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('price_net'));
    }

    /** Ledger items for the enrolments that exist already, with their first attempt and completion. */
    private function backfill(): void
    {
        DB::table('billing_settings')->insert(['created_at' => now(), 'updated_at' => now()]);

        $enrolments = DB::table('course_user')
            ->join('users', 'users.id', '=', 'course_user.user_id')
            ->join('companies', 'companies.id', '=', 'users.company_id')
            ->join('courses', 'courses.id', '=', 'course_user.course_id')
            ->where('users.role', 'learner')
            ->get([
                'course_user.user_id', 'course_user.course_id', 'course_user.created_at as enrolled_at',
                'users.name as learner_name', 'users.email as learner_email', 'users.company_id',
                'companies.name as company_name', 'companies.distributor_id', 'courses.title as course_title',
            ]);

        foreach ($enrolments as $enrolment) {
            $testIds = DB::table('tests')
                ->join('modules', 'modules.id', '=', 'tests.module_id')
                ->where('modules.course_id', $enrolment->course_id)
                ->pluck('tests.id');
            $attempts = DB::table('attempts')->where('user_id', $enrolment->user_id)->whereIn('test_id', $testIds);

            // Completed on the day the last missing test was first passed.
            $firstPasses = (clone $attempts)->where('is_passed', true)
                ->groupBy('test_id')
                ->selectRaw('test_id, min(submitted_at) as passed_at')
                ->pluck('passed_at');

            DB::table('billing_items')->insert([
                ...(array) $enrolment,
                'enrolled_at' => $enrolment->enrolled_at ?? now(),
                'started_at' => (clone $attempts)->min('started_at'),
                'completed_at' => $testIds->isNotEmpty() && $firstPasses->count() === $testIds->count() ? $firstPasses->max() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
