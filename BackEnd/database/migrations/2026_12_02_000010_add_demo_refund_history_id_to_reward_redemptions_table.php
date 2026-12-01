<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reward_redemptions', 'demo_refund_history_id')) {
            return;
        }

        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->bigInteger('demo_refund_history_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->dropColumn('demo_refund_history_id');
        });
    }
};

