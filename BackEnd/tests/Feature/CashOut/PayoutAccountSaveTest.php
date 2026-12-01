<?php
namespace Tests\Feature\CashOut;
use Tests\TestCase;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Models\PointsHistory;
use App\Services\CashOut\CashOutService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
class PayoutAccountSaveTest extends TestCase
{
 use DatabaseMigrations;
 use EmulatesTidbSnapshot;
 use MakesRedemptions;
 protected function beforeRefreshingDatabase(): void { $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName()); }
 private function login(): User { $u=User::create(['name'=>'Recipient owner','email'=>'recipient@test.local','role'=>'user','is_verified'=>1,'total_points'=>100]);Sanctum::actingAs($u,['*']);return $u; }
 private function input(string $number): array {return ['destination_type'=>'ewallet','provider'=>'GrabPay','account'=>$number];}
 public function test_two_numbers_for_the_same_provider_are_saved_without_cashout(): void {
  $u=$this->login();
  foreach(['0123456789','0123456790'] as $number) $this->postJson('/api/user/payout-accounts',$this->input($number))->assertCreated();
  $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(2,'accounts')->assertJsonMissing(['account'=>'60123456789']);
  $this->assertDatabaseCount('reward_redemptions',0);$this->assertSame(100,(int)$u->fresh()->total_points);
 }
 public function test_save_is_idempotent_and_enforces_five_numbers(): void {
  $this->login();for($i=0;$i<5;$i++)$this->postJson('/api/user/payout-accounts',$this->input('012345678'.$i))->assertCreated();
  $this->postJson('/api/user/payout-accounts',$this->input('0123456780'))->assertCreated();
  $this->postJson('/api/user/payout-accounts',$this->input('0123456789'))->assertStatus(422)->assertJsonPath('code','saved_account_limit');
  $this->assertDatabaseCount('user_payout_accounts',5);
 }
 public function test_bank_number_is_normalized_and_other_users_are_isolated(): void {
  $u=$this->login();$this->postJson('/api/user/payout-accounts',['destination_type'=>'bank','provider'=>'maybank','account'=>'7012 3456 4821'])->assertCreated();
  $this->assertDatabaseHas('user_payout_accounts',['user_id'=>$u->id,'bank_code'=>'maybank','account'=>'701234564821']);
  $other=User::create(['name'=>'Other','email'=>'other@test.local','role'=>'user','is_verified'=>1]);Sanctum::actingAs($other,['*']);$this->getJson('/api/user/payout-accounts')->assertJsonCount(0,'accounts');
 }
 public function test_invalid_number_cannot_be_saved(): void { $this->login();$this->postJson('/api/user/payout-accounts',$this->input('abc'))->assertStatus(422);$this->assertDatabaseCount('user_payout_accounts',0); }

 public function test_quarantined_destination_can_be_recovered_after_explicit_origin_review(): void
 {
  $owner = $this->login();
  $recipient = UserPayoutAccount::create(['user_id'=>$owner->id,'destination_type'=>'ewallet',
   'provider'=>'GrabPay','account'=>'60123456789']);
  $this->artisan('rvm:demo-accounts',['--classify-legacy'=>true,'--confirm'=>true])->assertSuccessful();
  $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(0,'accounts');
  $this->postJson('/api/user/payout-accounts',$this->input('0123456789'))->assertUnprocessable()
   ->assertJsonPath('code','invalid_destination');
  $this->artisan('rvm:demo-accounts',['--annotate'=>"recipient:{$recipient->id}",'--as'=>'real',
   '--reason'=>'Adi verified the owner and real destination origin','--confirm'=>true])->assertSuccessful();
  $this->postJson('/api/user/payout-accounts',$this->input('0123456789'))->assertCreated()
   ->assertJsonPath('account_id',$recipient->id);
  $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(1,'accounts');
  $this->assertDatabaseCount('user_payout_accounts',1);
  $this->assertSame(100,(int)$owner->fresh()->total_points);
  $this->assertDatabaseCount('points_history',0);
 }

 public function test_hostile_user_and_account_ids_are_ignored_when_saving(): void
 {
  $owner = $this->login();
  $other = User::create(['name'=>'Other','email'=>'hostile-other@test.local','role'=>'user','is_verified'=>1,'total_points'=>200]);
  $foreign = $this->realPayoutAccount(['user_id'=>$other->id,'destination_type'=>'ewallet','provider'=>'Boost','account'=>'60111111111']);
  $original = $foreign->fresh()->getRawOriginal();
  $id = $this->postJson('/api/user/payout-accounts', array_merge($this->input('0123456789'), [
   'user_id'=>$other->id, 'payout_account_id'=>$foreign->id,
  ]))->assertCreated()->json('account_id');
  $this->assertNotSame($foreign->id, $id);
  $this->assertDatabaseHas('user_payout_accounts', ['id'=>$id,'user_id'=>$owner->id,'provider'=>'GrabPay','account'=>'60123456789']);
  $this->assertSame($original, $foreign->fresh()->getRawOriginal());
  $this->assertDatabaseCount('user_payout_accounts',2);
 }

 public function test_suspended_user_cannot_save_a_payout_account(): void
 {
  $owner = $this->login();
  $owner->update(['account_status'=>'suspended']);
  $this->postJson('/api/user/payout-accounts', $this->input('0123456789'))
   ->assertForbidden()->assertJsonPath('account_suspended',true);
  $this->assertSame('account_suspended', $this->cashOutError(
   fn () => app(CashOutService::class)->savePayoutAccount($owner,$this->input('0123456789')),
  ));
  $this->assertDatabaseCount('user_payout_accounts',0);
  $this->assertSame(100,(int)$owner->fresh()->total_points);
  $this->assertDatabaseCount('points_history',0);
 }

 public function test_saving_destinations_never_changes_balances_or_ledgers(): void
 {
  $owner = $this->login();
  PointsHistory::create(['user_id'=>$owner->id,'type'=>'earned','points_change'=>100,'balance_after'=>100,'description'=>'Existing balance']);
  $balances = DB::table('users')->orderBy('id')->pluck('total_points','id')->all();
  $before = [];
  foreach (['points_history','reward_redemptions','transactions','cash_out_actions'] as $table) {
   $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
  }
  $this->postJson('/api/user/payout-accounts',$this->input('0123456789'))->assertCreated();
  $this->postJson('/api/user/payout-accounts',$this->input('+60 12 345 6789'))->assertCreated();
  $this->postJson('/api/user/payout-accounts',['destination_type'=>'bank','provider'=>'maybank','account'=>'7012 3456 4821'])->assertCreated();
  $this->postJson('/api/user/payout-accounts',$this->input('invalid'))->assertUnprocessable();
  $this->assertSame($balances, DB::table('users')->orderBy('id')->pluck('total_points','id')->all());
  foreach ($before as $table=>$rows) {
   $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table.' must remain unchanged');
  }
 }

 public function test_sixth_save_refuses_accounts_committed_during_lock_wait(): void
 {
  $owner = $this->login();
  $code = $this->afterStaleSnapshot(
   function ($peer) use ($owner) {
    foreach (range(0,4) as $i) {
     $peer->table('user_payout_accounts')->insert(['is_demo'=>false,'user_id'=>$owner->id,'destination_type'=>'ewallet',
      'provider'=>'GrabPay','account'=>'6012345678'.$i,'created_at'=>now(),'updated_at'=>now()]);
    }
   },
   fn () => $this->cashOutError(fn () => app(CashOutService::class)->savePayoutAccount($owner,$this->input('0123456789'))),
  );
  $this->assertSame('saved_account_limit',$code);
  $this->assertDatabaseCount('user_payout_accounts',5);
  $this->assertDatabaseMissing('user_payout_accounts',['user_id'=>$owner->id,'account'=>'60123456789']);
  $this->assertSame(100,(int)$owner->fresh()->total_points);
  $this->assertDatabaseCount('points_history',0);
 }

 public function test_suspension_committed_during_lock_wait_blocks_the_save(): void
 {
  $owner = $this->login();
  $code = $this->afterStaleSnapshot(
   fn ($peer) => $peer->table('users')->where('id',$owner->id)->update(['account_status'=>'suspended']),
   fn () => $this->cashOutError(fn () => app(CashOutService::class)->savePayoutAccount($owner,$this->input('0123456789'))),
  );
  $this->assertSame('account_suspended',$code);
  $this->assertDatabaseCount('user_payout_accounts',0);
  $this->assertSame(100,(int)$owner->fresh()->total_points);
 }
}
