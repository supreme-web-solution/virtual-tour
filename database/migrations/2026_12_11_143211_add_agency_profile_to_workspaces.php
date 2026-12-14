<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A workspace is an agency: it runs in agency mode (the full Agency Hub)
     * or creator mode (tours only), and keeps the agency's business profile.
     * Workspaces that already exist count as onboarded so nobody is stopped
     * by the new setup wizard.
     */
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('mode', 20)->default('agency')->after('is_personal');
            $table->json('agency_profile')->nullable()->after('branding');
            $table->timestamp('onboarded_at')->nullable()->after('agency_profile');
        });

        DB::table('workspaces')->update(['onboarded_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn(['mode', 'agency_profile', 'onboarded_at']);
        });
    }
};
