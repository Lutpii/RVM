<?php

namespace App\Console\Commands;

use App\Models\{Location, RvmMachine, User};
use App\Support\{AdminAudit, OpsPause};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class StationMapping extends Command
{
    protected $signature = 'rvm:stations
        {--report : Print a read-only JSON template; save originals privately outside Git and Render}
        {--apply= : Private reviewed JSON report; set location_id to an existing ID or null to create}
        {--confirm : Confirm the reviewed IDs, station pins and private rollback originals}
        {--admin-id= : Current active admin responsible for the atomic audit}';
    protected $description = 'Report station mapping for private review, or apply reviewed machine and station IDs';

    private const MACHINE_FIELDS = ['id', 'machine_code', 'machine_type', 'location_id', 'location_name', 'latitude', 'longitude', 'is_demo'];
    private const LOCATION_FIELDS = ['id', 'name', 'spot', 'latitude', 'longitude'];
    private const GROUPS = [
        'gambang' => ['UMPSA Gambang', 'FKOM, Main Lobby', ['RVM-001']],
        'pekan' => ['UMPSA Pekan', 'FTKEE, 2nd Floor', ['RVM-002']],
        'dsme' => ['DSME Puchong', null, ['RVM-DSME', 'CMP-DSME']],
        'pekan_hub' => ['UMPSA Pekan Hub', null, ['RVM-PEKAN', 'CMP-PEKAN', 'CPS-PEKAN']],
    ];

    public function handle(): int
    {
        try {
            $report = (bool) $this->option('report');
            $apply = $this->option('apply');
            if ($report === ($apply !== null) || ($report && ($this->option('confirm') || $this->option('admin-id') !== null))) {
                return $this->reject('choose_report_or_apply', 'use_report_or_apply_with_confirm_and_admin_id');
            }
            if ($report) {
                // A consistent read only: no operations initialization, locks, audit or filesystem writes.
                $result = DB::transaction(fn () => $this->makeReport($this->snapshot()));
            } else {
                if (!$this->option('confirm') || !ctype_digit((string) $this->option('admin-id')) || (int) $this->option('admin-id') < 1) {
                    return $this->reject('confirmation_and_admin_required', 'review_private_report_then_confirm_with_admin_id');
                }
                if (!is_file($apply) || !is_readable($apply)) return $this->reject('unreadable_mapping', 'supply_private_reviewed_json_file');
                $json = file_get_contents($apply);
                if (str_starts_with($json, "\xEF\xBB\xBF")) $json = substr($json, 3);
                try { $mapping = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
                catch (\JsonException $e) { return $this->reject('invalid_json', 'save_private_reviewed_report_as_utf8_json'); }
                $this->validateMapping($mapping);
                $hash = hash('sha256', json_encode($this->canonical($mapping), JSON_THROW_ON_ERROR));
                $result = $this->applyMapping($mapping, $hash, (int) $this->option('admin-id'));
            }
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (ValidationException $e) {
            return $this->reject('invalid_mapping', 'review_report_ids_and_resolve_pins', array_keys($e->errors()));
        } catch (\Throwable $e) {
            // Never print SQL, private file contents, credentials or audit exception text.
            return $this->reject('mapping_failed', 'check_ops_and_admin_then_review_current_report');
        }
    }

    private function reject(string $code, string $next, array $fields = []): int
    {
        $this->line(json_encode(['error' => $code, 'next' => $next, 'fields' => $fields], JSON_THROW_ON_ERROR));
        return self::FAILURE;
    }

    private function snapshot(bool $lock = false): array
    {
        // Take all machine rows before any station rows, including otherwise untouched members of a target.
        $machines = DB::table('rvm_machines')->orderBy('id');
        $locations = DB::table('locations')->orderBy('id');
        if ($lock) { $machines->lockForUpdate(); $locations->lockForUpdate(); }
        return ['machines' => $machines->get(self::MACHINE_FIELDS)->map(fn ($row) => (array) $row)->all(),
            'locations' => $locations->get(self::LOCATION_FIELDS)->map(fn ($row) => (array) $row)->all()];
    }

    private function makeReport(array $before): array
    {
        $byCode = collect($before['machines'])->keyBy('machine_code');
        $groups = []; $mapped = []; $missing = [];
        foreach (self::GROUPS as $key => [$name, $spot, $codes]) {
            $members = []; $pins = []; $hasMissingPin = false;
            foreach ($codes as $code) {
                $machine = $byCode->get($code);
                if (!$machine) { $missing[] = $code; continue; }
                $members[] = $machine['id'];
                $valid = $machine['latitude'] !== null && $machine['longitude'] !== null
                    && abs((float) $machine['latitude']) <= 90 && abs((float) $machine['longitude']) <= 180;
                if (!$valid) { $hasMissingPin = true; continue; }
                $pin = ['latitude' => $machine['latitude'], 'longitude' => $machine['longitude']];
                if (!in_array($pin, $pins)) $pins[] = $pin;
            }
            if (!$members) continue;
            sort($members, SORT_NUMERIC);
            $mapped = array_merge($mapped, $members);
            $status = $key === 'pekan_hub' ? 'simulated_no_pin'
                : (count($pins) > 1 ? 'conflicting_pins' : ($hasMissingPin ? 'missing_pin' : 'ready'));
            $pin = $status === 'ready' ? $pins[0] : ['latitude' => null, 'longitude' => null];
            $groups[] = ['key' => $key, 'machine_ids' => $members, 'location_id' => null,
                'station' => ['name' => $name, 'spot' => $spot] + $pin,
                'pin_candidates' => $pins, 'pin_status' => $status,
                'pin_reviewed' => in_array($status, ['ready', 'simulated_no_pin'], true)];
        }
        return ['version' => 1, 'before' => $before, 'groups' => $groups, 'missing_machine_codes' => $missing,
            'keep_machine_ids' => array_values(array_diff(array_column($before['machines'], 'id'), $mapped))];
    }

    private function validateMapping(mixed $mapping): void
    {
        Validator::make(is_array($mapping) ? $mapping : [], [
            'version' => 'required|integer|in:1', 'before' => 'required|array:machines,locations',
            'before.machines' => 'present|array', 'before.locations' => 'present|array',
            'groups' => 'required|array|min:1', 'groups.*' => 'required|array',
            'groups.*.key' => 'required|string|distinct', 'groups.*.machine_ids' => 'required|array|min:1',
            'groups.*.machine_ids.*' => 'required|integer|min:1|distinct',
            'groups.*.location_id' => 'present|nullable|integer|min:1',
            'groups.*.pin_reviewed' => 'required|accepted',
            'groups.*.station' => 'required|array:name,spot,latitude,longitude',
            'groups.*.station.name' => 'required|string|max:255', 'groups.*.station.spot' => 'present|nullable|string|max:160',
            'groups.*.station.latitude' => 'present|nullable|numeric|between:-90,90',
            'groups.*.station.longitude' => 'present|nullable|numeric|between:-180,180',
        ])->validate();
        foreach ($mapping['groups'] as $group) {
            $station = $group['station'];
            if (($station['latitude'] === null) !== ($station['longitude'] === null)
                || ($group['key'] === 'pekan_hub' && $station['latitude'] !== null)) {
                $this->invalid('station_pin');
            }
        }
    }

    private function applyMapping(array $mapping, string $hash, int $actorId): array
    {
        return DB::transaction(function () use ($mapping, $hash, $actorId) {
            OpsPause::assertOpen();
            $admin = User::whereKey($actorId)->lockForUpdate()->first();
            if (!$admin || !$admin->isAdminRole() || $admin->account_status === 'suspended') $this->invalid('admin_id');
            $before = $this->snapshot(true);
            $prior = DB::table('operational_audit_logs')->where('action', 'map_stations')
                ->where('details->extra->mapping_hash', $hash)->lockForUpdate()->first();
            if ($prior) {
                $evidence = json_decode($prior->details, true, 512, JSON_THROW_ON_ERROR);
                if ($this->canonical($before) !== $this->canonical($evidence['after'])) $this->invalid('post_apply_drift');
                return ['status' => 'no_op', 'mapping_hash' => $hash, 'location_ids' => $evidence['extra']['location_ids']];
            }
            if ($this->canonical($before) !== $this->canonical($mapping['before'])) $this->invalid('stale_originals');
            $expected = $this->makeReport($before);
            $groups = collect($mapping['groups'])->keyBy('key');
            if ($groups->keys()->sort()->values()->all() !== collect($expected['groups'])->pluck('key')->sort()->values()->all()) $this->invalid('groups');
            $targets = [];
            foreach ($expected['groups'] as $proposal) {
                $group = $groups[$proposal['key']];
                if ($group['machine_ids'] !== $proposal['machine_ids']
                    || $group['station']['name'] !== $proposal['station']['name']
                    || $group['station']['spot'] !== $proposal['station']['spot']) $this->invalid('reviewed_ids');
                if ($group['location_id'] === null) continue;
                $targetId = (int) $group['location_id'];
                if (in_array($targetId, $targets, true) || !collect($before['locations'])->contains('id', $targetId)) $this->invalid('location_id');
                // Renaming an explicitly selected target must not affect any unreviewed machine.
                foreach ($before['machines'] as $machine) {
                    if ($machine['location_id'] === $targetId && !in_array($machine['id'], $group['machine_ids'], true)) $this->invalid('target_has_other_members');
                }
                $targets[] = $targetId;
            }
            $locationIds = [];
            foreach ($mapping['groups'] as $group) {
                // This row was already locked in ascending order. Hydrate it with a current read,
                // since an enclosing transaction may have an older consistent-read snapshot.
                $location = $group['location_id'] === null ? Location::create($group['station'])
                    : Location::whereKey($group['location_id'])->lockForUpdate()->firstOrFail();
                $location->fill($group['station']);
                if ($location->isDirty()) $location->save();
                $locationIds[$group['key']] = $location->id;
                // No classification, spot, machine pin, session, transaction or ledger fields are updated.
                RvmMachine::whereIn('id', $group['machine_ids'])->where(function ($query) use ($location) {
                    $query->whereNull('location_id')->orWhere('location_id', '<>', $location->id);
                })->update(['location_id' => $location->id]);
            }
            $after = $this->snapshot(true);
            AdminAudit::record($admin, 'map_stations', 'location', reset($locationIds), __('messages.admin_station_mapping_applied'),
                ['before' => $before, 'after' => $after, 'mapping_hash' => $hash, 'location_ids' => $locationIds],
                ['messages.admin_station_mapping_applied', []]);
            return ['status' => 'applied', 'mapping_hash' => $hash, 'location_ids' => $locationIds];
        }, 3);
    }

    private function invalid(string $field): void
    {
        throw ValidationException::withMessages([$field => 'invalid']);
    }

    private function canonical(array $value): array
    {
        if (!array_is_list($value)) ksort($value);
        foreach ($value as &$item) if (is_array($item)) $item = $this->canonical($item);
        return $value;
    }
}
