<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReadsExcelDownloads;
use Tests\TestCase;

class VoucherExpiryOutputsTest extends TestCase
{
    use RefreshDatabase, ReadsExcelDownloads;

    private const TZ = 'Asia/Kuala_Lumpur';
    private User $owner;
    private User $admin;
    private RewardItem $item;
    private Carbon $now;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = Carbon::parse('2026-12-20 10:00', self::TZ);
        Carbon::setTestNow($this->now);
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => ['enabled' => true, 'allow_user_ids' => [], 'ticks_enabled' => false]]);
        $this->owner = $this->user();
        $this->admin = $this->user('admin');
        $this->item = RewardItem::create(['name' => 'Coffee', 'points_cost' => 100, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $accountRole = 'user'): User
    {
        $user = User::create(['name' => 'Owner '.Str::random(4), 'email' => Str::uuid().'@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 1000]);
        $user->forceFill(['account_role' => $accountRole, 'demo_total_points' => 1000])->save();
        return $user;
    }

    /** $expires: hours from now (negative = past), null = legacy row without deadline. */
    private function voucher(?float $expires, array $extra = [], ?User $owner = null, bool $demo = false): RewardRedemption
    {
        $row = new RewardRedemption(array_replace(['user_id' => ($owner ?? $this->owner)->id, 'reward_item_id' => $this->item->id,
            'reward_name' => 'Coffee', 'points_spent' => 100,
            'voucher_code' => ($demo ? 'DEMO-' : 'RVM-').Str::upper(Str::random(8))], $extra));
        $row->forceFill(['is_demo' => $demo,
            'expires_at' => $expires === null ? null : $this->now->copy()->addMinutes((int) round($expires * 60))])->save();
        return $row;
    }

    private function seedMix(): array
    {
        $rows = [];
        for ($i = 0; $i < 22; $i++) $rows['valid'][] = $this->voucher(24);
        $rows['legacy'] = $this->voucher(null);
        $rows['used'] = $this->voucher(24, ['used_at' => $this->now->copy()->subHour()]);
        $rows['usedExpired'] = $this->voucher(-24, ['used_at' => $this->now->copy()->subDays(3)]);
        $rows['expired'] = $this->voucher(-1);
        $rows['boundary'] = $this->voucher(0);
        $rows['demo'] = $this->voucher(24, [], null, true);
        $rows['demoExpired'] = $this->voucher(-2, [], null, true);
        $rows['demoUsed'] = $this->voucher(-2, ['used_at' => $this->now->copy()->subDays(3)], null, true);
        $rows['cashout'] = $this->voucher(null, ['voucher_code' => null, 'ewallet_provider' => 'TNG', 'ewallet_account' => '0123456789',
            'cash_amount_rm' => 1, 'payout_status' => 'pending']);
        return $rows;
    }

    public function test_filtered_outputs(): void
    {
        $rows = $this->seedMix();
        Sanctum::actingAs($this->admin, ['*']);

        // Status is applied BEFORE pagination: valid rows past the first page still count.
        $page = $this->getJson('/api/admin/redemptions?data=real&status=valid&per_page=20')->assertOk();
        $this->assertSame(23, $page->json('redemptions.total'));
        $this->assertSame(2, $page->json('redemptions.last_page'));
        $this->assertSame(['valid'], array_values(array_unique(array_column($page->json('redemptions.data'), 'status'))));
        $second = $this->getJson('/api/admin/redemptions?data=real&status=valid&per_page=20&page=2')->json('redemptions.data');
        $this->assertCount(3, $second);

        $expired = $this->getJson('/api/admin/redemptions?data=real&status=expired')->json('redemptions');
        $this->assertSame(2, $expired['total']);
        $this->assertEqualsCanonicalizing([$rows['expired']->id, $rows['boundary']->id], array_column($expired['data'], 'id'));
        $used = $this->getJson('/api/admin/redemptions?data=real&status=used')->json('redemptions');
        $this->assertEqualsCanonicalizing([$rows['used']->id, $rows['usedExpired']->id], array_column($used['data'], 'id'));
        $this->assertSame(27, $this->getJson('/api/admin/redemptions?data=real&status=all')->json('redemptions.total'));
        $this->assertSame(0, $this->getJson('/api/admin/redemptions?data=real&status=simulated')->json('redemptions.total'));

        $demo = fn (string $s) => array_column($this->getJson("/api/admin/redemptions?data=demo&status=$s")->json('redemptions.data'), 'id');
        $this->assertSame([$rows['demo']->id], $demo('simulated'));
        $this->assertSame([$rows['demoExpired']->id], $demo('simulated_expired'));
        $this->assertSame([$rows['demoUsed']->id], $demo('simulated_used'));

        $this->getJson('/api/admin/redemptions?data=real&status=bogus')->assertStatus(422);
        $this->get('/api/admin/redemptions/export?data=real&status=bogus', ['Accept' => 'application/json'])->assertStatus(422);

        // Export: same scope/status; appended status and MYT deadline columns, null label, cash-out N/A.
        $table = $this->excelTable($this->get('/api/admin/redemptions/export?data=real&status=expired'));
        $header = $table[0];
        $this->assertSame(['Voucher status', 'Valid until (MYT)'], array_slice($header, -2));
        $this->assertCount(3, $table);
        $codes = array_column(array_slice($table, 1), array_search('Voucher code', $header, true));
        $this->assertEqualsCanonicalizing([$rows['expired']->voucher_code, $rows['boundary']->voucher_code], $codes);
        $this->assertSame('Expired', $table[1][count($header) - 2]);

        $all = $this->excelTable($this->get('/api/admin/redemptions/export?data=real'));
        $byCode = [];
        foreach (array_slice($all, 1) as $line) $byCode[$line[array_search('Voucher code', $all[0], true)] ?? 'cash'] = array_slice($line, -2);
        $this->assertSame(['Valid', 'No expiry date'], $byCode[$rows['legacy']->voucher_code]);
        $this->assertSame(['Valid', '2026-12-21 10:00'], $byCode[$rows['valid'][0]->voucher_code]);
        $this->assertSame(['N/A', 'N/A'], $byCode['cash']);
        $this->assertSame(['Used', '2026-12-19 10:00'], $byCode[$rows['usedExpired']->voucher_code]);
    }

    public function test_active_summary(): void
    {
        $rows = $this->seedMix();
        $other = $this->user();
        $this->voucher(24, [], $other);
        $this->voucher(null, ['ewallet_provider' => 'TNG', 'ewallet_account' => '0123456789', 'cash_amount_rm' => 1,
            'payout_status' => 'pending']);
        $quarantined = $this->voucher(24);
        DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions', 'entity_id' => $quarantined->id,
            'revision' => 1, 'classification' => 'quarantine', 'reason' => 'test', 'created_at' => now()]);

        Sanctum::actingAs($this->owner, ['*']);
        // 22 future + 1 legacy (null); boundary/expired/used/cash-out/unavailable/other owner excluded.
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.active_vouchers', 23);

        // The next request after a deadline passes decrements the count.
        Carbon::setTestNow($this->now->copy()->addHours(24));
        $this->getJson('/api/user/account-summary')->assertJsonPath('summary.active_vouchers', 1);

        // Demo scope counts only demo vouchers by the same rule.
        Carbon::setTestNow($this->now);
        $demoUser = $this->user('demo');
        $this->voucher(1, [], $demoUser, true);
        $this->voucher(-1, [], $demoUser, true);
        $this->voucher(1, ['used_at' => $this->now], $demoUser, true);
        Sanctum::actingAs($demoUser, ['*']);
        $this->getJson('/api/user/account-summary')->assertJsonPath('summary.active_vouchers', 1);
        $this->assertNotNull($rows['legacy']->id);
    }
}
