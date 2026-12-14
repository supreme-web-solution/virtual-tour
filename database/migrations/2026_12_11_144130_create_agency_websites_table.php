<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An agency's public website: one per workspace, built from a template
     * and filled with editable content.
     */
    public function up(): void
    {
        Schema::create('agency_websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('template', 20)->default('modern');
            $table->string('font', 20)->default('sans');
            $table->json('content')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_websites');
    }
};
