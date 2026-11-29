<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cash_out_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('redemption_id')->constrained('reward_redemptions')->cascadeOnDelete();
            $t->enum('channel', ['telegram', 'email']);
            $t->enum('step', ['send', 'edit', 'reply', 'mail']);
            $t->enum('event', ['created', 'paid', 'rejected', 'failed']);
            $t->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('cash_out_notifications'); }
};
