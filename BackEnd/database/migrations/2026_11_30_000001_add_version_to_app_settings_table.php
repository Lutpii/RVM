<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// app_settings itself is created by 2026_11_24_000001 (admin settings store).
// Cash-out only adds the optimistic version counter used by CashOutSettings.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('app_settings', 'version')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1)->after('value');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_settings', 'version')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->dropColumn('version');
            });
        }
    }
};
