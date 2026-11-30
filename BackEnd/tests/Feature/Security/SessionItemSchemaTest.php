<?php

namespace Tests\Feature\Security;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class SessionItemSchemaTest extends TestCase
{
    // DDL commits implicitly in MySQL; upgrade coverage must run outside a test transaction.
    use DatabaseMigrations;

    private RecyclingSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::create([
            'name' => 'Schema user', 'email' => 'schema@example.test',
            'role' => 'user', 'is_verified' => true, 'total_points' => 125,
        ]);
        $machine = RvmMachine::create([
            'machine_code' => 'SCHEMA-1', 'name' => 'Schema machine',
            'location_name' => 'Test lobby', 'status' => 'active',
        ]);
        $this->session = RecyclingSession::create([
            'session_code' => 'SCHEMA-SESSION', 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 125,
        ]);
    }

    public function test_transaction_item_id_is_unique(): void
    {
        $item = $this->item();
        $first = Transaction::create($this->transactionData() + ['item_id' => $item->id]);
        $this->assertSame($item->id, $first->fresh()->item_id);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Duplicate entry');
        Transaction::create($this->transactionData() + ['item_id' => $item->id]);
    }

    public function test_existing_transactions_keep_null_item_id(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_create_session_items_table.php');
        $migration->down();
        $first = Transaction::create($this->transactionData());
        $second = Transaction::create($this->transactionData());
        $original = [$first->fresh()->getAttributes(), $second->fresh()->getAttributes()];

        $migration->up();

        foreach ([$first, $second] as $index => $transaction) {
            $saved = $transaction->fresh();
            $this->assertArrayHasKey('item_id', $saved->getAttributes());
            $this->assertNull($saved->item_id);
            $attributes = $saved->getAttributes();
            unset($attributes['item_id']);
            $this->assertSame($original[$index], $attributes);
        }
        $this->assertSame(125, $this->session->user()->firstOrFail()->total_points);
    }

    public function test_captured_item_persists_session_binding_and_nullable_lifecycle(): void
    {
        $item = $this->item()->fresh();

        $this->assertTrue($this->session->items()->sole()->is($item));
        $this->assertTrue($item->session->is($this->session));
        $this->assertSame($this->session->machine_id, $item->machine->id);
        $this->assertSame($this->session->user_id, $item->user->id);
        $this->assertSame('captured', $item->status);
        $this->assertFalse($item->is_mock);
        foreach (['image_path', 'material', 'confidence', 'quoted_points', 'credited_points',
            'simulated_points', 'deposit_job_id', 'deposit_reserved_at', 'dropped_at',
            'credited_at', 'reject_reason'] as $column) {
            $this->assertArrayHasKey($column, $item->getAttributes());
            $this->assertNull($item->$column, $column);
        }
    }

    public function test_item_persists_classification_deposit_and_credit_fields(): void
    {
        $item = $this->item();
        $item->update([
            'status' => SessionItem::CREDITED, 'image_path' => 'captures/item.jpg',
            'material' => 'plastic', 'confidence' => 0.9876, 'is_mock' => true,
            'quoted_points' => 5, 'credited_points' => 0, 'simulated_points' => 5,
            'deposit_job_id' => 'test-job', 'deposit_reserved_at' => now()->startOfSecond(),
            'dropped_at' => now()->startOfSecond(), 'credited_at' => now()->startOfSecond(), 'reject_reason' => 'test-reason',
        ]);

        $saved = $item->fresh();
        $this->assertSame('credited', $saved->status);
        $this->assertSame('captures/item.jpg', $saved->image_path);
        $this->assertSame('plastic', $saved->material);
        $this->assertSame('0.9876', $saved->confidence);
        $this->assertTrue($saved->is_mock);
        $this->assertSame(5, $saved->quoted_points);
        $this->assertSame(0, $saved->credited_points);
        $this->assertSame(5, $saved->simulated_points);
        $this->assertSame('test-job', $saved->deposit_job_id);
        $this->assertTrue($saved->deposit_reserved_at->equalTo($item->deposit_reserved_at));
        $this->assertTrue($saved->dropped_at->equalTo($item->dropped_at));
        $this->assertTrue($saved->credited_at->equalTo($item->credited_at));
        $this->assertSame('test-reason', $saved->reject_reason);
    }

    public function test_transaction_cannot_reference_a_missing_item(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('foreign key constraint fails');
        Transaction::create($this->transactionData() + ['item_id' => 999999]);
    }

    public function test_deleting_a_user_removes_their_items_and_credited_transactions(): void
    {
        // Account deletion (UserController::deleteAccount) relies on cascades from users.
        $item = $this->item();
        Transaction::create($this->transactionData() + ['item_id' => $item->id]);

        User::whereKey($this->session->user_id)->delete();

        $this->assertSame(0, SessionItem::count());
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, RecyclingSession::count());
    }

    private function item(): SessionItem
    {
        return SessionItem::create([
            'session_id' => $this->session->id, 'machine_id' => $this->session->machine_id,
            'user_id' => $this->session->user_id, 'status' => SessionItem::CAPTURED,
        ]);
    }

    private function transactionData(): array
    {
        return [
            'session_id' => $this->session->id, 'machine_id' => $this->session->machine_id,
            'user_id' => $this->session->user_id, 'material_selected' => 'plastic',
            'is_valid' => true, 'points_earned' => 5,
        ];
    }
}
