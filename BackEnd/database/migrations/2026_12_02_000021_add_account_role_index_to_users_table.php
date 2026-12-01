<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (MigrationGuards::hasIndex('users', 'users_account_role_index')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->index(['account_role']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['account_role']);
        });
    }
};

