<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an agency sells: priced virtual tour packages with what each includes.
     */
    public function up(): void
    {
        Schema::create('service_packages', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->string('currency', 3);
            $table->string('billing', 20)->default('one_off');
            $table->unsignedSmallInteger('scenes')->nullable();
            $table->boolean('includes_hotspots')->default(true);
            $table->boolean('includes_floor_plan')->default(false);
            $table->boolean('includes_branding')->default(true);
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->unsignedSmallInteger('hosting_months')->nullable();
            $table->json('add_ons')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_packages');
    }
};
