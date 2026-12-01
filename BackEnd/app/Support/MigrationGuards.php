<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class MigrationGuards
{
    public static function hasIndex(string $table, string $index): bool
    {
        // Laravel 10 has no Schema::hasIndex; MySQL and TiDB expose this metadata.
        return DB::selectOne(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $index]
        ) !== null;
    }
}
