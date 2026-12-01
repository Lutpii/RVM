<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('demo_generation_runs')) {
            return;
        }

        // Durable source and audit identities must not cascade with their subjects.
        Schema::create('demo_generation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('run_key')->unique();
            $table->string('kind', 16);
            $table->unsignedBigInteger('seed');
            $table->timestamp('window_start');
            $table->timestamp('window_end');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_generation_runs');
    }
};

