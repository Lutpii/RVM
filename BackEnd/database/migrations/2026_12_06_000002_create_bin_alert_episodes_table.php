<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Each object is guarded independently: MySQL/TiDB DDL is not transactional.
        $columns = [
            'bin_alert_episodes' => [
                'machine_id' => fn ($t) => $t->unsignedBigInteger('machine_id'),
                'material' => fn ($t) => $t->string('material', 16),
                'highest_band' => fn ($t) => $t->unsignedTinyInteger('highest_band'),
                'opened_at' => fn ($t) => $t->dateTime('opened_at'),
                'last_notified_at' => fn ($t) => $t->dateTime('last_notified_at')->nullable(),
                'acknowledged_by' => fn ($t) => $t->unsignedBigInteger('acknowledged_by')->nullable(),
                'acknowledged_actor_id' => fn ($t) => $t->unsignedBigInteger('acknowledged_actor_id')->nullable(),
                'acknowledged_at' => fn ($t) => $t->dateTime('acknowledged_at')->nullable(),
                'closed_at' => fn ($t) => $t->dateTime('closed_at')->nullable(),
            ],
            'bin_alert_states' => [
                'machine_id' => fn ($t) => $t->unsignedBigInteger('machine_id'),
                'material' => fn ($t) => $t->string('material', 16),
                'current_episode_id' => fn ($t) => $t->unsignedBigInteger('current_episode_id')->nullable(),
            ],
            'bin_alert_notifications' => [
                'episode_id' => fn ($t) => $t->unsignedBigInteger('episode_id'),
                'band' => fn ($t) => $t->unsignedTinyInteger('band'),
                'slot' => fn ($t) => $t->unsignedInteger('slot')->default(0),
                'status' => fn ($t) => $t->string('status', 16)->default('pending'),
                'attempts' => fn ($t) => $t->unsignedInteger('attempts')->default(0),
                'next_attempt_at' => fn ($t) => $t->dateTime('next_attempt_at'),
                'lease_token' => fn ($t) => $t->string('lease_token', 36)->nullable(),
                'lease_until' => fn ($t) => $t->dateTime('lease_until')->nullable(),
                'telegram_message_id' => fn ($t) => $t->unsignedBigInteger('telegram_message_id')->nullable(),
                'last_error' => fn ($t) => $t->string('last_error')->nullable(),
                'sent_at' => fn ($t) => $t->dateTime('sent_at')->nullable(),
            ],
        ];
        foreach ($columns as $name => $fields) {
            if (!Schema::hasTable($name)) Schema::create($name, fn (Blueprint $t) => $t->id());
            $fields['created_at'] = fn ($t) => $t->timestamp('created_at')->nullable();
            $fields['updated_at'] = fn ($t) => $t->timestamp('updated_at')->nullable();
            foreach ($fields as $column => $add) {
                if (!Schema::hasColumn($name, $column)) Schema::table($name, $add);
            }
        }
        foreach ([['bin_alert_states','bas_machine_material_uq',['machine_id','material']],
            ['bin_alert_notifications','ban_delivery_uq',['episode_id','band','slot']]] as [$table,$index,$fields]) {
            if (!MigrationGuards::hasIndex($table,$index)) Schema::table($table, fn ($t) => $t->unique($fields,$index));
        }
        foreach ([['bin_alert_episodes','bae_machine_fk','machine_id','rvm_machines','restrict'],
            ['bin_alert_episodes','bae_ack_user_fk','acknowledged_by','users','set null'],
            ['bin_alert_states','bas_machine_fk','machine_id','rvm_machines','restrict'],
            ['bin_alert_states','bas_episode_fk','current_episode_id','bin_alert_episodes','restrict'],
            ['bin_alert_notifications','ban_episode_fk','episode_id','bin_alert_episodes','restrict']] as [$table,$fk,$column,$target,$delete]) {
            if (!MigrationGuards::hasForeignKey($table,$fk)) Schema::table($table, fn ($t) => $t->foreign($column,$fk)->references('id')->on($target)->onDelete($delete));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bin_alert_notifications');
        Schema::dropIfExists('bin_alert_states');
        Schema::dropIfExists('bin_alert_episodes');
    }
};
