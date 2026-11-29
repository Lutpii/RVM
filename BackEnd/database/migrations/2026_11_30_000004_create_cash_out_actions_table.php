<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cash_out_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('redemption_id')->constrained('reward_redemptions')->cascadeOnDelete();
            $t->string('action', 32);
            $t->uuid('action_id')->unique();
            $t->string('payload_hash', 64);
            $t->uuid('claim_token')->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('result');
            $t->timestamp('created_at')->useCurrent();
        });
    }
    public function down(): void { Schema::dropIfExists('cash_out_actions'); }
};
