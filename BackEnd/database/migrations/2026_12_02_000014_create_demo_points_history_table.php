<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('demo_points_history')) {
            return;
        }

        // Durable source and audit identities must not cascade with their subjects.
        Schema::create('demo_points_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->bigInteger('points_change');
            $table->unsignedBigInteger('balance_after');
            $table->string('type', 16);
            $table->string('source_kind', 50);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('event_key')->unique();
            $table->timestamps();
            $table->index(['user_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_points_history');
    }
};

