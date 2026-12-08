<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Per-company login (ADR-0005) and company subdomains (ADR-0006): every
 * company gets a subdomain and one login method; users of Microsoft 365 and
 * Google companies are bound to their provider account on first login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable()->after('name');
            $table->string('login_method')->default('password')->after('subdomain');
            $table->string('microsoft_tenant_id')->nullable()->after('login_method');
            $table->string('google_domain')->nullable()->after('microsoft_tenant_id');
        });

        // Existing companies get a subdomain made from their name.
        $taken = config('portals.reserved', []);
        foreach (DB::table('companies')->orderBy('id')->get(['id', 'name']) as $company) {
            $base = Str::limit(Str::slug($company->name), 55, '') ?: 'ceg';
            $subdomain = $base;
            for ($i = 2; in_array($subdomain, $taken, true); $i++) {
                $subdomain = "{$base}-{$i}";
            }
            $taken[] = $subdomain;

            DB::table('companies')->where('id', $company->id)->update(['subdomain' => $subdomain]);
        }

        Schema::table('companies', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable(false)->change();
            $table->unique('subdomain');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('oauth_provider')->nullable()->after('password');
            $table->string('oauth_subject')->nullable()->after('oauth_provider');
            $table->unique(['oauth_provider', 'oauth_subject']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['oauth_provider', 'oauth_subject']);
            $table->dropColumn(['oauth_provider', 'oauth_subject']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique(['subdomain']);
            $table->dropColumn(['subdomain', 'login_method', 'microsoft_tenant_id', 'google_domain']);
        });
    }
};
