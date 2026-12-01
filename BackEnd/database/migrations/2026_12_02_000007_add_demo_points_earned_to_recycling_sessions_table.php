<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('recycling_sessions', 'demo_points_earned')) {
            return;
        }

        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->integer('demo_points_earned')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->dropColumn('demo_points_earned');
        });
    }
};

