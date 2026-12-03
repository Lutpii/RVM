<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL/TiDB DDL can commit before Laravel writes the migration ledger.
        if (!Schema::hasColumn('locations', 'spot')) {
            Schema::table('locations', fn (Blueprint $table) => $table->string('spot', 160)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('locations', 'spot')) {
            Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('spot'));
        }
    }
};
