<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // An identity snapshot, deliberately retained after the saved account is removed.
        Schema::table('reward_redemptions', fn (Blueprint $table) => $table->unsignedBigInteger('source_payout_account_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', fn (Blueprint $table) => $table->dropColumn('source_payout_account_id'));
    }
};
