<?php

use Database\Seeders\AgencyResourceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The resource centre: guides, sales scripts and document templates the
     * platform gives agencies. Starter content goes in with the table so a
     * new installation is not empty.
     */
    public function up(): void
    {
        Schema::create('agency_resources', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20);
            $table->string('title', 160);
            $table->string('summary', 255)->nullable();
            $table->text('body');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        (new AgencyResourceSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_resources');
    }
};
