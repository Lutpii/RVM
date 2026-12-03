<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/** Synthetic development data only; never a copy or sanitization of live records. */
class LocalFixtureSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Local fixtures require APP_ENV=local or testing.');
        }

        DB::transaction(function (): void {
            $users = [];
            foreach (['admin' => 'admin', 'user1' => 'user', 'user2' => 'user', 'demo' => 'demo'] as $name => $role) {
                // firstOrCreate preserves the fresh hash, balances and timestamps on repeat runs.
                $users[$name] = User::firstOrCreate(['email' => "$name@example.test"], [
                    'name' => 'Local fixture ' . ucfirst($name), 'password_hash' => Hash::make('password'),
                    'role' => $role === 'demo' ? 'user' : $role, 'is_verified' => 1,
                ]);
                if ($users[$name]->wasRecentlyCreated) {
                    $users[$name]->forceFill([
                        'account_role' => $role, 'total_points' => $name === 'user1' ? 10 : 0,
                        'demo_total_points' => $name === 'demo' ? 10 : 0,
                    ])->save();
                }
            }

            // Current migrations create RVM-001 at Main Lobby; reuse that empty default station.
            $defaultLocation = DB::table('locations')->where('name', 'Main Lobby')->first();
            if ($defaultLocation && !DB::table('locations')->where('name', 'FKOM')->exists()) {
                DB::table('locations')->where('id', $defaultLocation->id)->update(['name' => 'FKOM']);
            }
            $locations = [];
            foreach (['FKOM', 'FTKEE', 'DSME'] as $name) {
                $locations[$name] = $this->row('locations', ['name' => $name], []);
            }
            $machines = [];
            foreach (['RVM-001' => 'FKOM', 'RVM-002' => 'FTKEE', 'RVM-DSME' => 'DSME', 'DEMO-001' => 'FKOM'] as $code => $location) {
                $values = [
                    'name' => 'Local fixture ' . $code, 'location_name' => $location,
                    'location_id' => $locations[$location], 'machine_type' => 'rvm',
                    'status' => 'active', 'is_demo' => $code === 'DEMO-001',
                ];
                $machines[$code] = $this->row('rvm_machines', ['machine_code' => $code], $values);
                if ($code === 'RVM-001') {
                    DB::table('rvm_machines')->where('id', $machines[$code])->where('location_name', 'Main Lobby')
                        ->update($values);
                }
            }
            foreach ([['Local fixture notebook', 'Buku nota contoh tempatan', 'Buku catatan contoh lokal', 100],
                ['Local fixture bottle', 'Botol contoh tempatan', 'Botol contoh lokal', 200]] as [$en, $my, $id, $cost]) {
                $this->row('reward_items', ['name' => $my], [
                    'name_en' => $en, 'name_id' => $id, 'points_cost' => $cost,
                    'stock' => 20, 'is_active' => true,
                ]);
            }
            foreach (['user1' => 'RVM-001', 'demo' => 'DEMO-001'] as $name => $code) {
                $demo = $name === 'demo';
                $session = $this->row('recycling_sessions', ['session_code' => 'FIXTURE-' . strtoupper($name)], [
                    'user_id' => $users[$name]->id, 'machine_id' => $machines[$code],
                    'status' => 'completed', 'is_demo' => $demo, 'credit_currency' => $demo ? 'demo' : 'real',
                    'start_points' => 0, 'end_points' => $demo ? 0 : 10, 'points_earned' => $demo ? 0 : 10,
                    'demo_start_points' => 0, 'demo_end_points' => $demo ? 10 : 0,
                    'demo_points_earned' => $demo ? 10 : 0, 'total_items' => 1,
                    'started_at' => '2026-12-01 10:00:00', 'ended_at' => '2026-12-01 10:01:00',
                ]);
                $transaction = $this->row('transactions', ['session_id' => $session], [
                    'user_id' => $users[$name]->id, 'machine_id' => $machines[$code], 'is_demo' => $demo,
                    'material_selected' => 'plastic', 'ai_detected_type' => 'plastic', 'is_valid' => true,
                    'points_earned' => $demo ? 0 : 10, 'demo_points_earned' => $demo ? 10 : 0,
                ]);
                if ($demo) {
                    $this->row('demo_points_history', ['event_key' => 'local-fixture-demo-earned'], [
                        'user_id' => $users[$name]->id, 'points_change' => 10, 'balance_after' => 10,
                        'type' => 'earned', 'source_kind' => 'transaction', 'source_id' => $transaction,
                    ]);
                } else {
                    $this->row('points_history', ['transaction_id' => $transaction], [
                        'user_id' => $users[$name]->id, 'session_id' => $session,
                        'points_change' => 10, 'balance_after' => 10, 'type' => 'earned',
                        'description' => 'Local fixture recycling',
                    ]);
                }
            }
        });
    }

    private function row(string $table, array $key, array $values): int
    {
        $existing = DB::table($table)->where($key)->value('id');
        return $existing ?? DB::table($table)->insertGetId($key + $values + [
            'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00',
        ]);
    }
}
