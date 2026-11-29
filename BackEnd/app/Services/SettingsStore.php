<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\DB;

class SettingsStore
{
    public function get(string $key, ?array $default = null): ?array
    {
        $query = AppSetting::query()->whereKey($key);
        // Settings edits and their audits must read the current locked row,
        // including under MySQL's REPEATABLE READ transaction isolation.
        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }
        return $query->first()?->value ?? $default;
    }

    public function put(string $key, array $value): void
    {
        AppSetting::query()->upsert([
            ['key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR)],
        ], ['key'], ['value', 'updated_at']);
    }

    /** Initialize a missing setting atomically and return the database winner. */
    public function initialize(string $key, array $value): array
    {
        AppSetting::query()->insertOrIgnore([
            'key' => $key,
            'value' => json_encode($value, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A locking/current read sees a competing initializer even inside a
        // MySQL REPEATABLE READ transaction that already read the missing key.
        return AppSetting::query()->whereKey($key)->lockForUpdate()->firstOrFail()->value;
    }
}
