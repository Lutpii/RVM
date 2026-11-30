<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('recycling_sessions')->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained('rvm_machines');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('image_path')->nullable();
            $table->string('material', 20)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->boolean('is_mock')->default(false);
            $table->integer('quoted_points')->nullable();
            $table->integer('credited_points')->nullable();
            $table->integer('simulated_points')->nullable();
            $table->string('deposit_job_id')->nullable();
            $table->timestamp('deposit_reserved_at')->nullable();
            $table->timestamp('dropped_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamps();
            $table->index(['session_id', 'status']);
        });

        // One change per ALTER for TiDB; existing transactions remain unbound.
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('item_id')->nullable();
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->unique('item_id');
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreign('item_id')->references('id')->on('session_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['item_id']);
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['item_id']);
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('item_id');
        });
        Schema::dropIfExists('session_items');
    }
};
