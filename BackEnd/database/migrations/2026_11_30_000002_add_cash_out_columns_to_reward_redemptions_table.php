<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->dropForeign(['user_id']));
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable()->change());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->foreign('user_id')->references('id')->on('users')->nullOnDelete());

        // Independent ALTERs also keep TiDB column ordering restrictions out of this migration.
        foreach (['payout_status', 'payout_method', 'destination_type', 'bank_code', 'claim_token',
            'payout_reference', 'reject_reason', 'operation_id', 'create_payload_hash',
            'user_name_snapshot', 'user_email_snapshot', 'provenance'] as $column) {
            Schema::table('reward_redemptions', fn (Blueprint $t) => $t->string($column)->nullable());
        }
        foreach (['claimed_at', 'paid_at', 'refunded_at'] as $column) {
            Schema::table('reward_redemptions', fn (Blueprint $t) => $t->timestamp($column)->nullable());
        }
        foreach (['claimed_by', 'paid_by'] as $column) {
            Schema::table('reward_redemptions', fn (Blueprint $t) => $t->foreignId($column)->nullable()->constrained('users')->nullOnDelete());
        }
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->unsignedInteger('amount_sen')->nullable());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->json('rate_snapshot')->nullable());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->unsignedBigInteger('refund_points_history_id')->nullable()->unique());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->boolean('needs_reconciliation')->default(false));
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->text('reconciliation_note')->nullable());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->bigInteger('telegram_message_id')->nullable());
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->unique(['user_id', 'operation_id']));
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $t) {
            $t->dropForeign(['claimed_by']);
            $t->dropForeign(['paid_by']);
            // MySQL may use the composite unique index to support this foreign key.
            $t->dropForeign(['user_id']);
            $t->dropUnique(['user_id', 'operation_id']);
            $t->dropUnique(['refund_points_history_id']);
        });
        Schema::table('reward_redemptions', function (Blueprint $t) {
            $t->dropColumn(['payout_status', 'payout_method', 'destination_type', 'bank_code', 'claim_token',
                'payout_reference', 'reject_reason', 'operation_id', 'create_payload_hash',
                'user_name_snapshot', 'user_email_snapshot', 'provenance', 'claimed_at', 'paid_at',
                'refunded_at', 'claimed_by', 'paid_by', 'amount_sen', 'rate_snapshot', 'refund_points_history_id',
                'needs_reconciliation', 'reconciliation_note', 'telegram_message_id']);
        });
        // Keep nullable so a rollback cannot destroy payouts whose user was deleted.
        Schema::table('reward_redemptions', fn (Blueprint $t) => $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete());
    }
};
