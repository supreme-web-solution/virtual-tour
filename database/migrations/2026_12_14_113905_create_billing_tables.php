<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What agencies charge their clients: hosting that renews itself and the
     * invoices for it (and for one-off work). The platform never holds money.
     */
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->json('payment_settings')->nullable();
        });

        Schema::create('hosting_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('virtual_tour_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('price_cents');
            $table->string('currency', 3);
            $table->string('billing', 10);
            $table->date('next_renewal_on');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['status', 'next_renewal_on']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hosting_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_start')->nullable();
            $table->string('number', 30);
            $table->string('token', 40)->unique();
            $table->json('items');
            $table->unsignedBigInteger('total_cents');
            $table->string('currency', 3);
            $table->string('status', 10)->default('open');
            $table->date('due_on');
            $table->timestamp('sent_at')->nullable();
            $table->unsignedTinyInteger('reminders_sent')->default(0);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_method', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'number']);
            // A hosting period is only ever billed once.
            $table->unique(['hosting_subscription_id', 'period_start']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('hosting_subscriptions');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('payment_settings');
        });
    }
};
