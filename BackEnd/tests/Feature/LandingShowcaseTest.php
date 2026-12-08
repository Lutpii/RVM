<?php

namespace Tests\Feature;

use App\Models\{CompactorBatch, RvmMachine, User};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\DemoRole\ReportingTestCase;

class LandingShowcaseTest extends ReportingTestCase
{
    private function admin(): User
    {
        return User::create(['name' => 'Showcase admin', 'email' => uniqid('show-').'@test.local',
            'role' => 'admin', 'is_verified' => true]);
    }

    private function toggle(bool $on): void
    {
        Sanctum::actingAs($this->admin(), ['*']);
        $this->putJson('/api/admin/landing-showcase', ['enabled' => $on])->assertOk()
            ->assertJsonPath('showcase.enabled', $on);
        $this->app['auth']->forgetGuards();
    }

    /** One real and two demo plastic/aluminium items, a demo RVM and a demo compactor batch. */
    private function seedMixed(): void
    {
        $member = $this->member();
        $this->activity($member, 'real');
        $this->activity($member, 'demo');
        $this->activity(null, 'demo', 'aluminum');
        RvmMachine::create(['machine_code' => uniqid('DEMO-RVM-'), 'name' => 'Demo RVM', 'machine_type' => 'rvm', 'is_demo' => true]);
        $compactor = RvmMachine::create(['machine_code' => uniqid('DEMO-CMP-'), 'name' => 'Demo compactor',
            'machine_type' => 'compactor', 'is_demo' => true]);
        CompactorBatch::create(['machine_id' => $compactor->id, 'user_id' => $member->id, 'plastic_count' => 1,
            'aluminum_count' => 0, 'non_target_count' => 0, 'points_earned' => 0, 'carbon_kg' => 4, 'is_demo' => true]);
    }

    private function realRvms(): int
    {
        return RvmMachine::rvmOnly()->where('is_demo', false)->count();
    }

    public function test_off_preserves_response(): void
    {
        $this->seedMixed();
        $public = $this->getJson('/api/stats/public')->assertOk();
        $public->assertJsonPath('stats.items_recycled', 1)->assertJsonPath('stats.machines', $this->realRvms())
            ->assertJsonPath('stats.month.items_by_material.plastic', 1)->assertJsonPath('stats.month.items_by_material.aluminum', 0)
            ->assertJsonMissingPath('stats.showcase')->assertJsonMissingPath('stats.parts');
        $platform = $this->getJson('/api/platform/stats')->assertOk();
        $platform->assertJsonPath('stats.machines.compactor', 0)->assertJsonPath('stats.month.carbon_by_machine_kg.compactor', 0)
            ->assertJsonMissingPath('stats.showcase')->assertJsonMissingPath('stats.parts');
    }

    public function test_on_splits_every_total_month_material_type(): void
    {
        $this->seedMixed();
        $this->toggle(true);
        $realRvms = $this->realRvms();

        $public = $this->getJson('/api/stats/public')->assertOk()->json('stats');
        $this->assertTrue($public['showcase']);
        $this->assertSame([1, 2, 3], [$public['parts']['real']['items_recycled'], $public['parts']['demo']['items_recycled'], $public['items_recycled']]);
        $this->assertSame([$realRvms, 1, $realRvms + 1], [$public['parts']['real']['machines'], $public['parts']['demo']['machines'], $public['machines']]);
        $this->assertSame(['plastic' => 2, 'aluminum' => 1, 'paper' => 0], $public['month']['items_by_material']);
        $this->assertSame(['plastic' => 1, 'aluminum' => 1, 'paper' => 0], $public['parts']['demo']['month']['items_by_material']);
        $this->assertSame((int) now()->month, $public['month']['month']);
        $this->assertEqualsWithDelta($public['parts']['real']['carbon_saved_kg'] + $public['parts']['demo']['carbon_saved_kg'],
            $public['carbon_saved_kg'], 0.011);
        $this->assertGreaterThan($public['parts']['real']['carbon_saved_kg'], $public['carbon_saved_kg']);

        $platform = $this->getJson('/api/platform/stats')->assertOk()->json('stats');
        $this->assertTrue($platform['showcase']);
        $this->assertSame(1, $platform['parts']['demo']['machines']['compactor']);
        $this->assertSame(1, $platform['machines']['compactor']);
        $this->assertSame($realRvms + 1, $platform['machines']['rvm']);
        $this->assertEquals(4, $platform['parts']['demo']['month']['carbon_by_machine_kg']['compactor']);
        $this->assertEquals(0, $platform['parts']['real']['month']['carbon_by_machine_kg']['compactor']);
        $this->assertEqualsWithDelta($platform['parts']['real']['carbon_saved_kg'] + $platform['parts']['demo']['carbon_saved_kg'],
            $platform['carbon_saved_kg'], 0.002);
    }

    public function test_quarantine_unresolved_excluded(): void
    {
        $quarantined = $this->activity($this->member(), 'real');
        foreach (['transactions' => $quarantined->id, 'recycling_sessions' => $quarantined->session_id] as $entity => $id) {
            DB::table('demo_data_annotations')->insert(['entity_type' => $entity, 'entity_id' => $id,
                'revision' => 1, 'classification' => 'quarantine', 'reason' => 'Review']);
        }
        $this->activity(null, 'demo');
        $this->toggle(true);
        $this->getJson('/api/stats/public')->assertOk()->assertJsonPath('stats.items_recycled', 1)
            ->assertJsonPath('stats.parts.real.items_recycled', 0)->assertJsonPath('stats.parts.demo.items_recycled', 1);
    }

    public function test_admin_toggle_audited_immediate(): void
    {
        $this->seedMixed();
        $this->getJson('/api/admin/landing-showcase')->assertUnauthorized();
        Sanctum::actingAs($this->member(), ['*']);
        $this->putJson('/api/admin/landing-showcase', ['enabled' => true])->assertForbidden();
        $this->app['auth']->forgetGuards();

        // Cached real-only numbers must not survive the switch.
        $this->getJson('/api/stats/public')->assertJsonPath('stats.items_recycled', 1);
        $this->getJson('/api/platform/stats')->assertJsonMissingPath('stats.showcase');

        $admin = $this->admin();
        Sanctum::actingAs($admin, ['*']);
        $this->getJson('/api/admin/landing-showcase')->assertOk()->assertJsonPath('showcase.enabled', false)
            ->assertJsonPath('showcase.changed_at', null);
        $this->putJson('/api/admin/landing-showcase', ['enabled' => 'maybe'])->assertUnprocessable();
        $this->putJson('/api/admin/landing-showcase', [])->assertUnprocessable();
        $this->putJson('/api/admin/landing-showcase', ['enabled' => true])->assertOk()
            ->assertJsonPath('showcase.enabled', true)->assertJsonPath('showcase.changed_by_name', 'Showcase admin');
        $audit = DB::table('operational_audit_logs')->where('action', 'landing_showcase_updated')->sole();
        $this->assertSame('admin:'.$admin->id, $audit->principal);
        $details = json_decode($audit->details, true);
        $this->assertSame(['enabled' => false], $details['before']);
        $this->assertSame(['enabled' => true], $details['after']);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/stats/public')->assertJsonPath('stats.showcase', true)->assertJsonPath('stats.items_recycled', 3);
        $this->getJson('/api/platform/stats')->assertJsonPath('stats.showcase', true);

        Sanctum::actingAs($admin, ['*']);
        $this->putJson('/api/admin/landing-showcase', ['enabled' => false])->assertOk();
        $this->assertSame(2, DB::table('admin_logs')->where('action', 'landing_showcase_updated')->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/stats/public')->assertJsonPath('stats.items_recycled', 1)->assertJsonMissingPath('stats.showcase');
    }

    public function test_discovery_stays_real_only_in_showcase(): void
    {
        $this->seedMixed();
        $this->toggle(true);
        $codes = collect($this->getJson('/api/platform/locations?schema=stations_v2')->assertOk()->json('stations'))
            ->flatMap(fn ($station) => collect($station['machines'])->pluck('is_demo'));
        $this->assertNotContains(true, $codes->all());
    }
}
