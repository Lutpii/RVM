<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('rvm_machines', 'activity_count')) {
            return;
        }

        Schema::table('rvm_machines', function (Blueprint $table) {
            $table->unsignedInteger('activity_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('rvm_machines', function (Blueprint $table) {
            $table->dropColumn('activity_count');
        });
    }
};

