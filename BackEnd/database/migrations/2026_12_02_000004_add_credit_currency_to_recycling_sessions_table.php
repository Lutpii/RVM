<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('recycling_sessions', 'credit_currency')) {
            return;
        }

        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->string('credit_currency', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recycling_sessions', function (Blueprint $table) {
            $table->dropColumn('credit_currency');
        });
    }
};

