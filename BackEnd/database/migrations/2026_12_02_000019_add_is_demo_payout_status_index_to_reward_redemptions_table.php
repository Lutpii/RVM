<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (MigrationGuards::hasIndex('reward_redemptions', 'reward_redemptions_is_demo_payout_status_index')) {
            return;
        }

        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->index(['is_demo', 'payout_status']);
        });
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->dropIndex(['is_demo', 'payout_status']);
        });
    }
};

