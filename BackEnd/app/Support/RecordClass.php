<?php

namespace App\Support;

use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\Transaction;
use App\Models\UserPayoutAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Immutable origin, independent of an owner's current role or feature flag. */
final class RecordClass
{
    public static function ofSession(RecyclingSession $record): string
    {
        return self::classify($record, self::knownDemoSession($record));
    }

    public static function ofTransaction(Transaction $record): string
    {
        $session = $record->session()->first();
        return self::classify($record, $session && self::knownDemoSession($session));
    }

    public static function ofRedemption(RewardRedemption $record): string
    {
        return self::classify($record, $record->payout_method === 'simulated'
            || str_starts_with($record->voucher_code ?? '', 'DEMO-'));
    }

    public static function ofPayoutAccount(UserPayoutAccount $record): string
    {
        return self::classify($record);
    }

    public static function payable(RewardRedemption $record): bool { return self::ofRedemption($record) === 'real'; }
    public static function simulatable(RewardRedemption $record): bool { return self::ofRedemption($record) === 'demo'; }

    private static function knownDemoSession(RecyclingSession $record): bool
    {
        return $record->is_demo === true || str_starts_with($record->session_code ?? '', 'DEMO-')
            || self::inManifest($record);
    }

    private static function inManifest(Model $record): bool
    {
        // Both generation and conversion manifests use durable source-row references.
        return DB::table('demo_source_keys')->where('entity_type', $record->getTable())
            ->where('entity_id', $record->id)->exists();
    }

    private static function classify(Model $record, bool $knownDemo = false): string
    {
        if ($knownDemo || $record->is_demo === true || self::inManifest($record)) return 'demo';
        $annotation = DB::table('demo_data_annotations')->where('entity_type', $record->getTable())
            ->where('entity_id', $record->id)->orderByDesc('revision')->value('classification');
        if ($annotation !== null) {
            return in_array($annotation, ['real', 'demo', 'quarantine'], true) ? $annotation : 'quarantine';
        }
        return $record->is_demo === false ? 'real' : 'unresolved';
    }
}
