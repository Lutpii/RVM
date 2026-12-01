<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('user_payout_accounts', 'is_demo')) {
            return;
        }

        Schema::table('user_payout_accounts', function (Blueprint $table) {
            $table->boolean('is_demo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_payout_accounts', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};

