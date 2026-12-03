<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course access (ADR-0007, ADR-0008): a course is put in a distributor's
 * catalogue, made available to that distributor's companies, and every
 * learner of a company must still be enrolled one by one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_distributor', function (Blueprint $table): void {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('distributor_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['course_id', 'distributor_id']);
        });

        Schema::create('company_course', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['company_id', 'course_id']);
        });

        Schema::create('course_user', function (Blueprint $table): void {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->primary(['course_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_user');
        Schema::dropIfExists('company_course');
        Schema::dropIfExists('course_distributor');
    }
};
