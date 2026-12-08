<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The resumable chunked upload also carries single material files (PDF or
 * video) into an existing module (ADR-0009). Such an upload has a module_id,
 * no pass score, and ends with the material it created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_uploads', function (Blueprint $table): void {
            $table->unsignedTinyInteger('pass_score')->nullable()->change();
            $table->foreignId('module_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('course_uploads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('material_id');
            $table->dropConstrainedForeignId('module_id');
        });

        Schema::table('course_uploads', function (Blueprint $table): void {
            $table->unsignedTinyInteger('pass_score')->default(60)->nullable(false)->change();
        });
    }
};
