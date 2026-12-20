<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->index();
            $table->string('kind', 20);
            $table->string('message', 500);
            $table->string('source')->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('occurred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_events');
    }
};
