<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reward_redemptions', 'is_demo')) {
            return;
        }

        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->boolean('is_demo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};

