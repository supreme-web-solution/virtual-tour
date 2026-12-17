<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Google Street View publishing is back, for real 360° photos only.
     */
    public function up(): void
    {
        if (! Schema::hasTable('google_connections')) {
            Schema::create('google_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('google_email')->nullable();
                $table->text('refresh_token');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('street_view_publications')) {
            Schema::create('street_view_publications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tour_scene_id')->constrained()->cascadeOnDelete();
                $table->string('status', 20)->default('pending');
                $table->string('photo_id')->nullable();
                $table->text('share_link')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
                $table->unique('tour_scene_id');
            });
        }

        // Paid plans get it; an administrator can change that per plan.
        DB::table('plans')->get(['id', 'price_monthly', 'entitlements'])->each(function (object $plan): void {
            $entitlements = json_decode((string) $plan->entitlements, true);

            if (is_array($entitlements) && ! array_key_exists('street_view', $entitlements)) {
                $entitlements['street_view'] = $plan->price_monthly === null || $plan->price_monthly > 0;
                DB::table('plans')->where('id', $plan->id)->update(['entitlements' => json_encode($entitlements)]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('street_view_publications');
        Schema::dropIfExists('google_connections');
    }
};
