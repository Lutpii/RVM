<?php

namespace Tests\Feature;

use App\Models\{AdminLog, RvmMachine, User};
use App\Services\{BinAlerts, BinLevels};
use App\Services\CashOut\TelegramClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BinAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00', 'Asia/Kuala_Lumpur'));
        // Only transport is fake: episode, lease, retry and audit persistence are real.
        $this->app->instance(TelegramClient::class, new class extends TelegramClient {
            public array $results = [123];
            public array $messages = [];
            public array $episodeCounts = [];
            public function send(string $html, ?array $urlButton = null, ?int $replyTo = null): ?int
            {
                $this->messages[] = $html;
                $this->episodeCounts[] = DB::table('bin_alert_episodes')->count();
                $result = count($this->results) > 1 ? array_shift($this->results) : $this->results[0];
                if ($result instanceof \Throwable) throw $result;
                return $result;
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(): User
    {
        $admin = User::create(['name' => 'Capacity admin', 'email' => uniqid().'@test.local', 'role' => 'admin']);
        Sanctum::actingAs($admin);
        return $admin;
    }

    protected function machine(array $attrs = []): RvmMachine
    {
        return RvmMachine::create($attrs + ['machine_code' => uniqid('ALERT-'), 'name' => 'Capacity <RVM>',
            'location_name' => 'Lobby', 'machine_type' => 'rvm', 'status' => 'active', 'plastic_level' => 90]);
    }

    protected function projection(string $scope = 'real'): array
    {
        return $this->getJson('/api/admin/bin-alerts?scope='.$scope)->assertOk()->json();
    }

    public function test_activation_delivery_matrix(): void
    {
        $this->admin();
        $client = app(TelegramClient::class);
        $client->results = [null, new \RuntimeException('secret transport URL'), 123];
        foreach ([80, 90, 100] as $level) $this->machine(['plastic_level' => $level]);
        $demo = $this->machine(['is_demo' => true]);
        $service = app(BinAlerts::class);
        $this->assertSame(RvmMachine::rvmOnly()->count(), $service->reconcileExisting());
        $this->assertSame(RvmMachine::rvmOnly()->count(), $service->reconcileExisting());
        $this->assertDatabaseCount('bin_alert_episodes', 4);
        $this->assertDatabaseCount('bin_alert_notifications', 3); // demo panel only
        $this->assertEquals([80,90,100], DB::table('bin_alert_notifications')->orderBy('band')->pluck('band')->all());
        $service->sendDue();
        $this->assertEquals([4,4,4],$client->episodeCounts, 'Reconcile all machines before sender I/O');
        $this->assertSame(1, DB::table('bin_alert_notifications')->where('status','sent')->count());
        $row = DB::table('bin_alert_notifications')->where('band',80)->sole();
        $this->assertSame(1, $row->attempts);
        $this->assertSame('pending', $row->status);
        $this->assertStringNotContainsString('secret', DB::table('bin_alert_notifications')->where('band',90)->value('last_error'));
        $this->assertSame(0, $service->sendDue());
        $this->travel(1)->minutes();
        $this->assertSame(2, $service->sendDue());
        $this->assertSame(3, DB::table('bin_alert_notifications')->where('status','sent')->count());
        $this->assertStringContainsString('&lt;RVM&gt;', $client->messages[0]);
        $episode = DB::table('bin_alert_episodes')->where('highest_band',90)->where('machine_id','!=',$demo->id)->sole();
        $this->postJson('/api/admin/bin-alerts/'.$episode->id.'/ack', ['scope'=>'real'])->assertOk();
        $snapshot = (array) DB::table('bin_alert_episodes')->find($episode->id);
        $service->reconcileExisting();
        $this->assertEquals($snapshot, (array) DB::table('bin_alert_episodes')->find($episode->id));
        // Crash after claim: a live lease is skipped, the expired lease keeps its identity.
        $m = $this->machine(['plastic_level'=>80]); $service->evaluate($m);
        $n = DB::table('bin_alert_notifications')->orderByDesc('id')->first();
        DB::table('bin_alert_notifications')->where('id',$n->id)->update(['status'=>'sending','lease_token'=>'old','lease_until'=>now()->utc()->addMinute()]);
        $this->assertSame(0, $service->sendDue());
        $this->travel(1)->minutes();
        $this->assertSame(1, $service->sendDue());
        $this->assertDatabaseHas('bin_alert_notifications',['id'=>$n->id,'status'=>'sent','telegram_message_id'=>123]);
    }

    public function test_episode_transitions(): void
    {
        $this->admin();
        $service = app(BinAlerts::class);
        $machine = $this->machine(['plastic_level'=>80]);
        $service->evaluate($machine);
        $id = $this->projection()['alerts'][0]['episode_id'];
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack', ['scope'=>'real'])->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-03 22:00:00', 'Asia/Kuala_Lumpur'));
        $set = fn ($level) => $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level'=>$level])->assertOk();
        $set(90);
        $this->assertNull(DB::table('bin_alert_episodes')->find($id)->acknowledged_at);
        $this->assertSame(0,$service->sendDue());
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertOk();
        $set(100);
        $service->sendDue();
        $this->assertSame(1,DB::table('bin_alert_notifications')->where('episode_id',$id)->where('band',100)->where('status','sent')->count());
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertOk();
        $ack = DB::table('bin_alert_episodes')->find($id)->acknowledged_at;
        foreach ([99,95,100,90,85,90,80,79.99,75] as $level) $set($level);
        $this->assertSame($id,(int) DB::table('bin_alert_states')->where('machine_id',$machine->id)->where('material','plastic')->value('current_episode_id'));
        $this->assertSame($ack,DB::table('bin_alert_episodes')->find($id)->acknowledged_at);
        $this->assertSame(100,DB::table('bin_alert_episodes')->find($id)->highest_band);
        $this->assertSame(1,DB::table('bin_alert_notifications')->where('episode_id',$id)->where('status','sent')->count());
        $this->assertSame(0,$this->projection()['warning_count']);
        $set(74.99);
        $this->assertNotNull(DB::table('bin_alert_episodes')->find($id)->closed_at);
        $set(80);
        $next = $this->projection()['alerts'][0]['episode_id'];
        $this->assertNotEquals($id,$next);
        $this->assertDatabaseHas('bin_alert_notifications',['episode_id'=>$next,'band'=>80,'slot'=>0]);
        $this->assertSame(0,DB::table('operational_audit_logs')->where('action','bin_pickup')->count());
        foreach ([['materials'=>['plastic'],'level'=>1],['materials'=>['plastic'],'plastic_level'=>0],['materials'=>[]],['materials'=>['glass']]] as $bad) {
            $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',$bad)->assertUnprocessable();
        }
        $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',['materials'=>['plastic'],'scope'=>'real'])->assertOk()->assertJsonPath('warning_count',0);
        $this->assertDatabaseHas('operational_audit_logs',['action'=>'bin_pickup']);
        $this->assertSame(0.0,$machine->fresh()->plastic_level);
    }

    public function test_reminders_quiet_hours_and_recross(): void
    {
        $this->admin(); $service=app(BinAlerts::class); $machine=$this->machine();
        Carbon::setTestNow(Carbon::parse('2026-12-03 00:59:00','UTC')); // 08:59 MYT
        $service->evaluate($machine); $this->assertSame(1,$service->sendDue());
        $this->travel(359)->minutes(); $service->reconcileExisting(); $this->assertSame(0,$service->sendDue());
        $this->travel(1)->minutes(); $service->reconcileExisting(); $this->assertSame(1,$service->sendDue());
        app(BinLevels::class)->set($machine,['plastic_level'=>85],auth()->user());
        $this->travel(6)->hours(); $service->reconcileExisting(); $this->assertSame(0,$service->sendDue());
        app(BinLevels::class)->set($machine,['plastic_level'=>90],auth()->user());
        $this->assertSame(1,$service->sendDue());
        Carbon::setTestNow(Carbon::parse('2026-12-04 06:59:00','Asia/Kuala_Lumpur'));
        $service->reconcileExisting(); $this->assertSame(0,$service->sendDue());
        $this->travel(1)->minutes(); $this->assertSame(1,$service->sendDue());
        $this->assertSame(1,DB::table('bin_alert_notifications')->where('band',90)->where('slot',0)->count());
    }

    public function test_scoped_capacity_races(): void
    {
        $this->getJson('/api/admin/bin-alerts')->assertUnauthorized();
        $admin=$this->admin(); $service=app(BinAlerts::class);
        $real=$this->machine(['plastic_level'=>100]); $demo=$this->machine(['is_demo'=>true,'plastic_level'=>80]);
        $real->forceFill(['fault_active'=>true,'last_seen_at'=>now()->subDay()])->save();
        $service->reconcileExisting();
        $this->assertSame(1,$this->projection()['warning_count']);
        $this->assertSame(1,$this->projection('demo')['warning_count']);
        $this->assertSame(0,$this->projection('quarantine')['warning_count']);
        $this->getJson('/api/admin/bin-alerts?scope=all')->assertUnprocessable();
        $id=$this->projection()['alerts'][0]['episode_id'];
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'demo'])->assertNotFound();
        $this->postJson('/api/admin/machines/'.$demo->id.'/bins/reset',['scope'=>'real','materials'=>['plastic']])->assertNotFound();
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertOk()->assertJsonPath('warning_count',1);
        $dsme=$this->machine(['machine_code'=>'RVM-DSME']);
        $this->postJson('/api/admin/machines/'.$dsme->id.'/bins/reset',['materials'=>['plastic']])->assertConflict();
        $fail=fn () => throw new \RuntimeException('audit failure'); AdminLog::creating($fail);
        $this->withoutExceptionHandling();
        try {
            try { $this->postJson('/api/admin/machines/'.$real->id.'/bins/reset',['materials'=>['plastic']]); $this->fail('Must roll back'); }
            catch (\RuntimeException $e) { $this->assertSame('audit failure',$e->getMessage()); }
            $this->assertSame(100.0,$real->fresh()->plastic_level);
            $this->assertNull(DB::table('bin_alert_episodes')->find($id)->closed_at);
            try { $this->putJson('/api/admin/machines/'.$real->id.'/bin-levels',['aluminum_level'=>80]); $this->fail('Must roll back new episode'); }
            catch (\RuntimeException $e) { $this->assertSame('audit failure',$e->getMessage()); }
            $this->assertSame(0.0,$real->fresh()->aluminum_level);
            $this->assertDatabaseMissing('bin_alert_episodes',['machine_id'=>$real->id,'material'=>'aluminum']);
        } finally { AdminLog::flushEventListeners(); }
        $this->withExceptionHandling();
        $admin->update(['role'=>'user','account_role'=>'user']);
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertForbidden();
    }

    public function test_retry_delays_and_recross_keep_the_delivery_identity(): void
    {
        $admin=$this->admin(); $machine=$this->machine(['plastic_level'=>80]);
        $client=app(TelegramClient::class); $client->results=[null];
        $service=app(BinAlerts::class); $service->evaluate($machine);
        $id=DB::table('bin_alert_notifications')->sole()->id;
        foreach ([1,5,15,60,60] as $attempt=>$minutes) {
            $this->assertSame(0,$service->sendDue());
            $row=DB::table('bin_alert_notifications')->find($id);
            $this->assertSame($attempt+1,$row->attempts);
            $this->assertEquals(now()->utc()->addMinutes($minutes)->toDateTimeString(),$row->next_attempt_at);
            app(BinLevels::class)->set($machine,['plastic_level'=>79.99],$admin);
            app(BinLevels::class)->set($machine,['plastic_level'=>80],$admin);
            $this->assertSame($row->next_attempt_at,DB::table('bin_alert_notifications')->find($id)->next_attempt_at);
            $this->travel($minutes)->minutes();
        }
        $client->results=[123]; $this->assertSame(1,$service->sendDue());
        $this->assertDatabaseCount('bin_alert_notifications',1);
        $this->assertDatabaseHas('bin_alert_notifications',['id'=>$id,'status'=>'sent','attempts'=>6]);
    }

    public function test_selected_reset_refuses_unresolved_deposits_and_preserves_other_materials(): void
    {
        $admin=$this->admin(); $machine=$this->machine(['aluminum_level'=>80]);
        app(BinAlerts::class)->evaluate($machine);
        $session=\App\Models\RecyclingSession::create(['session_code'=>uniqid('RESET-'),'machine_id'=>$machine->id,'user_id'=>$admin->id,'status'=>'active']);
        $item=$session->items()->create(['machine_id'=>$machine->id,'user_id'=>$admin->id,'status'=>\App\Models\SessionItem::NEEDS_CHECK,'material'=>'plastic']);
        $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',['materials'=>['plastic']])->assertConflict();
        $this->assertSame(90.0,$machine->fresh()->plastic_level);
        $item->update(['status'=>\App\Models\SessionItem::CREDITED]);
        $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',['materials'=>['plastic']])->assertOk()->assertJsonPath('warning_count',1);
        $this->assertSame(80.0,$machine->fresh()->aluminum_level);
        $this->assertDatabaseHas('bin_alert_episodes',['machine_id'=>$machine->id,'material'=>'aluminum','closed_at'=>null]);
        $this->assertNotNull(DB::table('bin_alert_episodes')->where('machine_id',$machine->id)->where('material','plastic')->value('closed_at'));
    }

    public function test_accepted_item_crossing_is_atomic_and_replay_does_not_open_another_episode(): void
    {
        $machine=$this->machine(['plastic_level'=>79.75]);
        $levels=app(BinLevels::class);
        $levels->addAccepted($machine,'plastic',0.5,'task16-accepted');
        $levels->addAccepted($machine,'plastic',0.5,'task16-accepted');
        $this->assertSame(80.25,$machine->fresh()->plastic_level);
        $this->assertDatabaseCount('bin_alert_episodes',1);
        $this->assertDatabaseCount('bin_alert_notifications',1);
    }

    public function test_bin_check_refuses_full_only_at_one_hundred_percent(): void
    {
        $actor=$this->admin(); $machine=$this->machine();
        $session=\App\Models\RecyclingSession::create(['session_code'=>uniqid('CHECK-'),'machine_id'=>$machine->id,'user_id'=>$actor->id,'status'=>'active']);
        foreach ([[79.99,false],[80,false],[89.99,false],[90,false],[99.99,false],[100,true]] as [$level,$full]) {
            $machine->update(['plastic_level'=>$level]);
            $this->postJson('/api/transactions/check-bin',['session_code'=>$session->session_code,'material_selected'=>'plastic'])
                ->assertOk()->assertJsonPath('bin_full',$full);
        }
    }

    public function test_acknowledgement_stays_writable_while_emptying_is_paused(): void
    {
        $admin=$this->admin(); $machine=$this->machine();
        app(BinAlerts::class)->evaluate($machine);
        $id=DB::table('bin_alert_episodes')->sole()->id;
        \App\Support\OpsPause::set(true,$admin,'task16-test');
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertOk()->assertJsonPath('warning_count',1);
        $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',['materials'=>['plastic']])->assertStatus(503)->assertJsonPath('code','paused_for_maintenance');
        $this->assertSame(90.0,$machine->fresh()->plastic_level);
    }

    public function test_fake_telegram_drill_requires_message_id_and_localizes_estimated_height(): void
    {
        $this->admin(); $machine=$this->machine(['plastic_level'=>80]);
        $this->app->instance(TelegramClient::class,new TelegramClient());
        config(['services.telegram.bot_token'=>'test-token','services.telegram.admin_chat_id'=>'test-chat']);
        Http::fake(['api.telegram.org/*'=>Http::sequence()->push(['ok'=>true,'result'=>[]])->push(['ok'=>true,'result'=>['message_id'=>777]])]);
        $service=app(BinAlerts::class); $service->evaluate($machine);
        $this->assertSame(0,$service->sendDue());
        $this->travel(1)->minutes();
        app()->setLocale('my');
        $this->assertSame(1,$service->sendDue());
        Http::assertSent(fn ($request) => str_contains($request['text'],'Anggaran') && str_contains($request['text'],'&lt;RVM&gt;'));
        $this->assertDatabaseHas('bin_alert_notifications',['telegram_message_id'=>777,'status'=>'sent','attempts'=>2]);
    }
}
