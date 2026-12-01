<?php

namespace Tests\Unit;

use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Support\RecordClass;
use App\Support\ReportingScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecordClassTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    private function annotate($record, int $revision, string $class): void
    {
        DB::table('demo_data_annotations')->insert(['entity_type' => $record->getTable(),
            'entity_id' => $record->id, 'revision' => $revision, 'classification' => $class,
            'reason' => 'Reviewed fixture', 'created_at' => now()->subMinutes($revision)]);
    }

    /** The same hand-labelled fixtures drive both the PHP and SQL contracts. */
    private function fixtures(): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'class@test.local', 'role' => 'user', 'total_points' => 99]);
        $machine = RvmMachine::create(['machine_code' => 'CLASS-M', 'name' => 'M', 'location_name' => 'Lobby']);
        $rows = [];
        foreach ([false, true] as $demo) {
            foreach (['real', 'demo', 'quarantine'] as $annotation) {
                $session = RecyclingSession::create(['session_code' => 'S-' . count($rows),
                    'user_id' => $owner->id, 'machine_id' => $machine->id, 'start_points' => 0]);
                $session->forceFill(['is_demo' => $demo])->save();
                $this->annotate($session, 1, 'quarantine');
                $this->annotate($session, 3, $annotation);
                $this->annotate($session, 2, 'demo');
                $rows[] = [$session, $demo ? 'demo' : $annotation];
                $tx = Transaction::create(['session_id' => $session->id, 'user_id' => $owner->id,
                    'machine_id' => $machine->id, 'material_selected' => 'aluminum']);
                $tx->forceFill(['is_demo' => false])->save();
                $this->annotate($tx, 1, 'real');
                $rows[] = [$tx, $demo ? 'demo' : 'real'];
            }
        }
        foreach ([null, false, true] as $marker) {
            foreach ([null, 'real', 'demo', 'quarantine'] as $annotation) {
                foreach ([RewardRedemption::class, UserPayoutAccount::class] as $model) {
                    $attrs = $model === RewardRedemption::class
                        ? ['user_id' => $owner->id, 'reward_name' => 'Fixture', 'points_spent' => 10]
                        : ['user_id' => $owner->id, 'destination_type' => 'ewallet', 'provider' => 'tng', 'account' => '01234567' . count($rows)];
                    $row = $model::create($attrs)->forceFill(['is_demo' => $marker]);
                    $row->save();
                    if ($annotation) {
                        $this->annotate($row, 1, 'quarantine');
                        $this->annotate($row, 2, $annotation);
                    }
                    $rows[] = [$row, $marker === true ? 'demo' : ($annotation ?? ($marker === false ? 'real' : 'unresolved'))];
                }
            }
        }
        foreach ([['voucher_code' => 'DEMO-ABC'], ['payout_method' => 'simulated']] as $evidence) {
            $r = RewardRedemption::create($evidence + ['user_id' => $owner->id, 'reward_name' => 'Known demo', 'points_spent' => 10]);
            $r->forceFill(['is_demo' => false])->save();
            $this->annotate($r, 1, 'demo');
            $this->annotate($r, 2, 'real');
            $rows[] = [$r, 'demo'];
        }
        $coded = RecyclingSession::create(['session_code' => 'DEMO-ORIGIN', 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'start_points' => 0]);
        $this->annotate($coded, 1, 'real');
        $rows[] = [$coded, 'demo'];
        $linked = Transaction::create(['session_id' => $coded->id, 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'material_selected' => 'aluminum']);
        $rows[] = [$linked, 'demo'];
        // MySQL BOOLEAN is TINYINT: Eloquent casts every nonzero value to true.
        $nonzero = RecyclingSession::create(['session_code' => 'NONZERO-MARKER', 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'start_points' => 0]);
        DB::table('recycling_sessions')->where('id', $nonzero->id)->update(['is_demo' => 2]);
        $rows[] = [$nonzero, 'demo'];
        $nonzeroTx = Transaction::create(['session_id' => $nonzero->id, 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'material_selected' => 'aluminum']);
        $rows[] = [$nonzeroTx, 'demo'];
        foreach ([RewardRedemption::class, UserPayoutAccount::class, Transaction::class] as $model) {
            $source = collect($rows)->first(fn ($pair) => get_class($pair[0]) === $model)[0];
            // Choose a separate row, so manifest membership cannot mask this marker.
            $candidate = $model::where('id', '!=', $source->id)->orderBy('id')->firstOrFail();
            DB::table($candidate->getTable())->where('id', $candidate->id)->update(['is_demo' => 2]);
            foreach ($rows as &$pair) {
                if ($pair[0]->getTable() === $candidate->getTable() && $pair[0]->id === $candidate->id) $pair[1] = 'demo';
            }
            unset($pair);
        }
        // Durable manifest membership remains positive evidence even after a later real annotation.
        foreach ([RecyclingSession::class, Transaction::class, RewardRedemption::class, UserPayoutAccount::class] as $model) {
            $source = collect($rows)->first(fn ($pair) => get_class($pair[0]) === $model)[0];
            DB::table('demo_source_keys')->insert(['source_key' => 'conversion:' . $source->getTable(),
                'run_id' => 100, 'entity_type' => $source->getTable(), 'entity_id' => $source->id]);
            foreach ($rows as &$pair) {
                if ($pair[0]->getTable() === $source->getTable() && $pair[0]->id === $source->id) $pair[1] = 'demo';
            }
            unset($pair);
        }
        // Current owner role must never change any historical classification.
        $owner->forceFill(['account_role' => 'demo'])->save();
        return $rows;
    }

    private function classify($row): string
    {
        return match (get_class($row)) {
            RecyclingSession::class => RecordClass::ofSession($row),
            Transaction::class => RecordClass::ofTransaction($row),
            RewardRedemption::class => RecordClass::ofRedemption($row),
            UserPayoutAccount::class => RecordClass::ofPayoutAccount($row),
        };
    }

    public function test_known_demo_precedence_latest_revision_and_legacy_null(): void
    {
        foreach ($this->fixtures() as [$row, $want]) {
            $row = $row->fresh();
            $this->assertSame($want, $this->classify($row), $row->getTable() . ':' . $row->id);
            if ($row instanceof RewardRedemption) {
                $this->assertSame($want === 'real', RecordClass::payable($row));
                $this->assertSame($want === 'demo', RecordClass::simulatable($row));
            }
        }
    }

    public function test_php_and_sql_classifiers_agree(): void
    {
        $fixtures = $this->fixtures();
        foreach ([RecyclingSession::class, Transaction::class, RewardRedemption::class, UserPayoutAccount::class] as $model) {
            foreach (['real', 'demo', 'quarantine', 'unresolved'] as $class) {
                $expected = [];
                foreach ($fixtures as [$row, $want]) {
                    if (get_class($row) !== $model) continue;
                    $this->assertSame($want, $this->classify($row->fresh()));
                    if ($want === $class) $expected[] = $row->id;
                }
                sort($expected);
                $actual = ReportingScope::applyClass($model::query(), (new $model)->getTable(), $class)
                    ->orderBy('id')->pluck('id')->all();
                $this->assertSame($expected, $actual, $model . ':' . $class);
            }
        }
    }
}
