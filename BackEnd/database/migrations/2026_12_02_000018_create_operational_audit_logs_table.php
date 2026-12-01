<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operational_audit_logs')) {
            return;
        }

        // Durable source and audit identities must not cascade with their subjects.
        Schema::create('operational_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('principal', 100);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');
            $table->json('details');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_audit_logs');
    }
};

