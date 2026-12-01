<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('transactions', 'demo_points_earned')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->integer('demo_points_earned')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('demo_points_earned');
        });
    }
};

