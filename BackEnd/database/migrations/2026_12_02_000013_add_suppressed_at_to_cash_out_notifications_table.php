<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cash_out_notifications', 'suppressed_at')) {
            return;
        }

        Schema::table('cash_out_notifications', function (Blueprint $table) {
            $table->timestamp('suppressed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_out_notifications', function (Blueprint $table) {
            $table->dropColumn('suppressed_at');
        });
    }
};

