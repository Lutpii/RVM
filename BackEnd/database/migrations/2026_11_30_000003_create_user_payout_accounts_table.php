<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_payout_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('destination_type', 16);
            $t->string('provider', 50);
            $t->string('bank_code', 50)->nullable();
            $t->string('account', 50);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'destination_type', 'provider', 'account'], 'payout_account_destination_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('user_payout_accounts'); }
};
