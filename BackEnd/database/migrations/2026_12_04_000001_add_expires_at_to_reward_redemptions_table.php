<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Voucher deadline (UTC, see App\Casts\UtcDateTime). Existing rows stay NULL
// = "No expiry date": no retroactive expiry.
return new class extends Migration
{
    public function up(): void
    {
        // MySQL/TiDB DDL can commit before Laravel writes the migration ledger:
        // each object is guarded on its own.
        if (!Schema::hasColumn('reward_redemptions', 'expires_at')) {
            Schema::table('reward_redemptions', fn (Blueprint $table) => $table->dateTime('expires_at', 0)->nullable());
        }
        if (!MigrationGuards::hasIndex('reward_redemptions', 'rr_user_expires_idx')) {
            Schema::table('reward_redemptions', fn (Blueprint $table) => $table->index(['user_id', 'expires_at'], 'rr_user_expires_idx'));
        }
    }

    public function down(): void
    {
        if (MigrationGuards::hasIndex('reward_redemptions', 'rr_user_expires_idx')) {
            Schema::table('reward_redemptions', fn (Blueprint $table) => $table->dropIndex('rr_user_expires_idx'));
        }
        if (Schema::hasColumn('reward_redemptions', 'expires_at')) {
            Schema::table('reward_redemptions', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        }
    }
};
