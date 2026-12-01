<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('demo_source_keys')) {
            return;
        }

        // Durable source and audit identities must not cascade with their subjects.
        Schema::create('demo_source_keys', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->unique();
            $table->unsignedBigInteger('run_id');
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_source_keys');
    }
};

