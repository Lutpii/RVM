<?php
namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Durable identities. Call only inside an ops-admitted transaction. NULL entity_id is a tombstone. */
final class DemoSources
{
    public function run(string $key, string $kind, int $seed, CarbonInterface $from, CarbonInterface $through): int
    {
        $row = DB::table('demo_generation_runs')->where('run_key', $key)->lockForUpdate()->first();
        if ($row) return (int) $row->id;
        return DB::table('demo_generation_runs')->insertGetId(['run_key' => $key, 'kind' => $kind,
            'seed' => $seed, 'window_start' => $from, 'window_end' => $through, 'created_at' => now()]);
    }

    public function reserve(int $runId, string $key, string $table): ?int
    {
        if (DB::table('demo_source_keys')->where('source_key', $key)->lockForUpdate()->first()) return null;
        return DB::table('demo_source_keys')->insertGetId(['run_id' => $runId, 'source_key' => $key,
            'entity_type' => $table, 'entity_id' => null, 'created_at' => now()]);
    }

    public function attach(int $sourceId, int $entityId): void
    {
        DB::table('demo_source_keys')->where('id', $sourceId)->update(['entity_id' => $entityId]);
    }
}
