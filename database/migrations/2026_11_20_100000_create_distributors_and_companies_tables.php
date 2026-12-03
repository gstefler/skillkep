<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Organisations (ADR-0008): a distributor sells to companies, and every
 * company belongs to exactly one distributor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('vat_id')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('vat_id')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
        Schema::dropIfExists('distributors');
    }
};
