<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Card subscriptions that renew themselves: a grace period when a payment
     * fails, and the free days an attempt started with.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('grace_ends_at')->nullable()->after('current_period_end');
        });

        Schema::table('plan_payments', function (Blueprint $table) {
            // Days before the first charge: a free trial, or time already paid for.
            $table->unsignedSmallInteger('trial_days')->default(0)->after('currency');
            $table->boolean('is_free_trial')->default(false)->after('trial_days');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('grace_ends_at'));
        Schema::table('plan_payments', fn (Blueprint $table) => $table->dropColumn(['trial_days', 'is_free_trial']));
    }
};
