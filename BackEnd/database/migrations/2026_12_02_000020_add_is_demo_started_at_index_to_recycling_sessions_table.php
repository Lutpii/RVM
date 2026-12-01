<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (MigrationGuards::hasIndex('recycling_sessions', 'recycling_sessions_is_demo_started_at_index')) {
            return;
        }

        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->index(['is_demo', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->dropIndex(['is_demo', 'started_at']);
        });
    }
};

