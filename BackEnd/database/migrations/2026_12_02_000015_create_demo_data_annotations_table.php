<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('demo_data_annotations')) {
            return;
        }

        // Durable source and audit identities must not cascade with their subjects.
        Schema::create('demo_data_annotations', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id');
            $table->unsignedInteger('revision');
            $table->string('classification', 16);
            $table->text('reason');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['entity_type', 'entity_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_data_annotations');
    }
};

