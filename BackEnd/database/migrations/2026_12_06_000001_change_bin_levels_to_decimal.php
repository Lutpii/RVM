<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('rvm_machines')) return;
        foreach (['aluminum_level', 'plastic_level', 'glass_level', 'paper_level'] as $column) {
            $metadata = DB::selectOne('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', ['rvm_machines', $column]);
            if (!$metadata) {
                DB::statement("ALTER TABLE rvm_machines ADD `{$column}` DECIMAL(5,2) NOT NULL DEFAULT 0");
            } elseif ($metadata->COLUMN_TYPE !== 'decimal(5,2)' || $metadata->IS_NULLABLE !== 'NO' || (float) $metadata->COLUMN_DEFAULT !== 0.0 || $metadata->COLUMN_DEFAULT === null) {
                DB::statement("ALTER TABLE rvm_machines MODIFY `{$column}` DECIMAL(5,2) NOT NULL DEFAULT 0");
            }
        }
    }

    public function down(): void
    {
        // Additive compatibility: never truncate accepted fractional history.
    }
};
