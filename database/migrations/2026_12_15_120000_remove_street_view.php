<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Google Street View publishing was removed, so its tables and the plan
     * entitlement that switched it on go too.
     */
    public function up(): void
    {
        Schema::dropIfExists('street_view_publications');
        Schema::dropIfExists('google_connections');

        DB::table('plans')->get(['id', 'entitlements'])->each(function (object $plan): void {
            $entitlements = json_decode((string) $plan->entitlements, true);

            if (is_array($entitlements) && array_key_exists('street_view', $entitlements)) {
                unset($entitlements['street_view']);
                DB::table('plans')->where('id', $plan->id)->update(['entitlements' => json_encode($entitlements)]);
            }
        });
    }

    /**
     * Street View publishing is gone for good, so there is nothing to bring back.
     */
    public function down(): void
    {
        Schema::create('google_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('google_email')->nullable();
            $table->text('refresh_token');
            $table->timestamps();
        });
    }
};
