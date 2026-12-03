<?php

namespace App\Support;

use App\Models\AdminLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AdminAudit
{
    /**
     * The caller owns the transaction and already holds the ordered user locks.
     * Let write failures escape so the operation and both audit rows roll back.
     * No locks, schema changes or transaction boundaries are introduced here.
     */
    public static function record(User $admin, string $action, string $targetType, int $targetId,
        string $details, array $extra = [], ?array $i18n = null): void
    {
        $i18nFields = $i18n ? ['message_key' => $i18n[0], 'params' => (object) $i18n[1]] : [];
        $legacyDetails = array_merge(['message' => $details], $extra, $i18nFields);
        $evidence = array_merge([
            'original_actor_id' => $admin->id,
            'actor_snapshot' => ['id' => $admin->id, 'name' => $admin->name, 'account_role' => $admin->effectiveRole()],
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before' => $extra['before'] ?? null,
            'after' => $extra['after'] ?? null,
            'message' => $details,
            'extra' => $extra,
        ], $i18nFields);

        // Validate both payloads before either INSERT; invalid evidence must fail closed.
        $legacyJson = json_encode($legacyDetails, JSON_THROW_ON_ERROR);
        $evidenceJson = json_encode($evidence, JSON_THROW_ON_ERROR);
        DB::table('operational_audit_logs')->insert([
            'principal' => 'admin:' . $admin->id,
            'actor_id' => $admin->id,
            'action' => $action,
            'details' => $evidenceJson,
            'created_at' => now(),
        ]);
        AdminLog::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $legacyJson,
        ]);
    }
}
