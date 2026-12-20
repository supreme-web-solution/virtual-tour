<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_checks', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique();
            $table->string('state', 20);
            $table->string('message', 500)->nullable();
            $table->string('balance_label')->nullable();
            $table->decimal('usage_percent', 6, 1)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_checks');
    }
};
