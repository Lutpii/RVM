<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        foreach (['point_adjustment_operations', 'point_notices'] as $table) {
            $columns = $table === 'point_adjustment_operations' ? [
                'request_key' => ['string', 64], 'payload_hash' => ['char', 64], 'operation_type' => ['string', 16],
                'actor_id' => ['unsignedBigInteger', null, true], 'user_id' => ['unsignedBigInteger', null, true],
                'original_actor_id' => ['unsignedBigInteger'], 'original_user_id' => ['unsignedBigInteger', null, true],
                'currency' => ['string', 8], 'direction' => ['string', 8], 'amount' => ['unsignedBigInteger', null, true],
                'reason_code' => ['string', 32, true], 'reason_text' => ['string', 160, true], 'internal_note' => ['text', null, true],
                'ledger_table' => ['string', 32, true], 'ledger_id' => ['unsignedBigInteger', null, true], 'response_json' => ['json', null, true],
            ] : [
                'user_id' => ['unsignedBigInteger', null, true], 'original_user_id' => ['unsignedBigInteger'],
                'currency' => ['string', 8], 'ledger_table' => ['string', 32], 'ledger_id' => ['unsignedBigInteger'],
                'direction' => ['string', 8], 'points' => ['unsignedBigInteger'], 'balance_after' => ['unsignedBigInteger'],
                'reason_code' => ['string', 32, true], 'reason_text' => ['string', 160, true], 'seen_at' => ['timestamp', null, true],
            ];
            $columns += ['created_at' => ['timestamp', null, true], 'updated_at' => ['timestamp', null, true]];
            $addColumn = static function (Blueprint $t, string $name, array $definition): void {
                $column = isset($definition[1]) ? $t->{$definition[0]}($name, $definition[1]) : $t->{$definition[0]}($name);
                if ($definition[2] ?? false) $column->nullable();
            };
            if (!Schema::hasTable($table)) Schema::create($table, function (Blueprint $t) use ($columns, $addColumn) {
                $t->id();
                foreach ($columns as $name => $definition) $addColumn($t, $name, $definition);
            });
            foreach ($columns as $name => $definition) {
                if (!Schema::hasColumn($table, $name)) Schema::table($table, fn (Blueprint $t) => $addColumn($t, $name, $definition));
            }
        }
        foreach ([['point_adjustment_operations', 'pao_request_key_uq', ['request_key'], true],
            ['point_notices', 'pn_ledger_uq', ['ledger_table', 'ledger_id'], true],
            ['point_notices', 'pn_unseen_idx', ['user_id', 'currency', 'seen_at'], false]] as [$table, $name, $columns, $unique]) {
            if (!MigrationGuards::hasIndex($table, $name)) Schema::table($table, fn (Blueprint $t) => $unique ? $t->unique($columns, $name) : $t->index($columns, $name));
        }
        foreach ([['point_adjustment_operations', 'actor_id', 'pao_actor_fk'],
            ['point_adjustment_operations', 'user_id', 'pao_user_fk'], ['point_notices', 'user_id', 'pn_user_fk']] as [$table, $column, $name]) {
            if (!MigrationGuards::hasForeignKey($table, $name)) Schema::table($table,
                fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on('users')->nullOnDelete());
        }

        // Adjustment notices refer to the real ledger indefinitely. A user deletion
        // must detach that legacy ledger, rather than cascade away its evidence.
        if (MigrationGuards::hasForeignKey('points_history', 'points_history_user_id_foreign')) {
            Schema::table('points_history', fn (Blueprint $t) => $t->dropForeign('points_history_user_id_foreign'));
        }
        $column = DB::selectOne("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'points_history' AND column_name = 'user_id'");
        if ($column->IS_NULLABLE !== 'YES') DB::statement('ALTER TABLE points_history MODIFY user_id BIGINT UNSIGNED NULL');
        if (!MigrationGuards::hasForeignKey('points_history', 'ph_user_retained_fk')) Schema::table('points_history',
            fn (Blueprint $t) => $t->foreign('user_id', 'ph_user_retained_fk')->references('id')->on('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::dropIfExists('point_notices');
        Schema::dropIfExists('point_adjustment_operations');
        // Do not reinstate CASCADE or NOT NULL: detached historical ledger rows are permanent.
    }
};
