<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user belongs to at most one organisation (ADR-0008): learners and
 * company admins to a company, distributor admins to a distributor,
 * superadmins to neither.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('learner')->index()->after('email');
            $table->foreignId('distributor_id')->nullable()->after('role')->constrained('distributors')->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->after('distributor_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->after('company_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropConstrainedForeignId('distributor_id');
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
