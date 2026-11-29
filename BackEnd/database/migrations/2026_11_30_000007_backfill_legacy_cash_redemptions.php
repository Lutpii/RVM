<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('reward_redemptions')->whereNotNull('ewallet_provider')->whereNull('payout_status')
            ->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $user = DB::table('users')->find($row->user_id);
                    DB::table('reward_redemptions')->where('id', $row->id)->update([
                        'payout_status' => 'paid', 'payout_method' => 'manual', 'destination_type' => 'ewallet',
                        'payout_reference' => 'LEGACY', 'provenance' => 'legacy', 'paid_at' => $row->created_at,
                        'amount_sen' => (int) round((float) $row->cash_amount_rm * 100),
                        'user_name_snapshot' => $user?->name, 'user_email_snapshot' => $user?->email,
                    ]);
                }
            });
    }
    public function down(): void
    {
        DB::table('reward_redemptions')->where('provenance', 'legacy')->update([
            'payout_status' => null, 'payout_method' => null, 'destination_type' => null,
            'payout_reference' => null, 'provenance' => null, 'paid_at' => null, 'amount_sen' => null,
            'user_name_snapshot' => null, 'user_email_snapshot' => null,
        ]);
    }
};
