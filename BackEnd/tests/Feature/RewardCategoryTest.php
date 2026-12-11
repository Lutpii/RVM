<?php

namespace Tests\Feature;

use App\Models\{AdminLog, RewardCategory, RewardItem, User};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\DemoRole\ReportingTestCase;

class RewardCategoryTest extends ReportingTestCase
{
    private function asAdmin(): User
    {
        $admin = $this->member('admin');
        Sanctum::actingAs($admin, ['*']);
        return $admin;
    }

    private function category(array $input = []): int
    {
        return $this->postJson('/api/admin/reward-categories', $input + [
            'name' => 'Makanan', 'name_en' => 'Food', 'name_id' => 'Makanan ID',
        ])->assertCreated()->json('category.id');
    }

    public function test_category_matrix(): void
    {
        $this->getJson('/api/admin/reward-categories')->assertUnauthorized();
        Sanctum::actingAs($this->member(), ['*']);
        foreach (['get', 'post', 'put', 'delete'] as $method) {
            $path = '/api/admin/reward-categories'.(in_array($method, ['put', 'delete']) ? '/1' : '');
            $this->{$method.'Json'}($path, ['name' => 'No'])->assertForbidden();
        }
        $this->postJson('/api/admin/reward-categories/1/reassign', ['target_id' => 2])->assertForbidden();
        $admin = $this->asAdmin();
        $id = $this->category(['name' => '  Makanan  ', 'name_en' => ' Food ']);
        $this->getJson('/api/admin/reward-categories')->assertOk()
            ->assertJsonPath('categories.0.name', 'Makanan')->assertJsonPath('categories.0.name_en', 'Food');
        $this->postJson('/api/admin/reward-categories', ['name' => 'makanan', 'name_en' => 'Food', 'name_id' => 'Makanan ID'])
            ->assertOk()->assertJsonPath('category.id', $id)->assertJsonPath('reused', true);
        $this->postJson('/api/admin/reward-categories', ['name' => 'MAKANAN', 'name_en' => 'Different'])
            ->assertConflict();
        foreach ([['name' => '  '], ['name' => str_repeat('a', 51)], ['name' => 'Good', 'name_id' => str_repeat('a', 51)], ['name' => '!!!']] as $bad) {
            $this->postJson('/api/admin/reward-categories', $bad)->assertUnprocessable();
        }

        $legacy = RewardItem::create(['name' => 'Coffee', 'category' => 'Lama', 'category_en' => 'Old',
            'category_id' => 'Lama ID', 'points_cost' => 10, 'is_active' => true]);
        $this->putJson('/api/admin/reward-items/'.$legacy->id, ['name' => 'Coffee renamed'])->assertOk();
        $this->assertSame('Lama ID', $legacy->fresh()->category_id);
        $this->putJson('/api/admin/reward-items/'.$legacy->id, ['reward_category_id' => $id])->assertOk()
            ->assertJsonPath('reward_item.reward_category.id', $id)->assertJsonPath('reward_item.category', 'Makanan');
        $this->assertInstanceOf(RewardCategory::class, $legacy->fresh()->rewardCategory);
        $snapshot = $this->voucher($this->member(), false, uniqid('CAT-'));
        $snapshot->update(['reward_item_id' => $legacy->id]);
        $before = DB::table('reward_redemptions')->where('id', $snapshot->id)->first();
        $this->putJson('/api/admin/reward-categories/'.$id, ['name' => 'Minuman', 'name_en' => null, 'name_id' => 'Minuman ID'])->assertOk();
        $adminList = $this->getJson('/api/admin/reward-items')->assertOk()->assertJsonPath('reward_items.data.0.category', 'Minuman')
            ->assertJsonPath('reward_items.data.0.category_en', 'Old')->assertJsonPath('reward_items.data.0.category_id', 'Minuman ID');
        $this->assertSame(['id', 'name', 'name_en', 'name_id'], array_keys($adminList->json('reward_items.data.0.reward_category')));
        $this->getJson('/api/user/reward-items')->assertOk()->assertJsonPath('reward_items.0.reward_category_id', $id)
            ->assertJsonPath('reward_items.0.category', 'Minuman')->assertJsonPath('reward_items.0.category_en', 'Old');
        $this->assertEquals($before, DB::table('reward_redemptions')->where('id', $snapshot->id)->first());
        $this->deleteJson('/api/admin/reward-categories/'.$id)->assertConflict();
        $target = $this->category(['name' => 'Hadiah']);
        $this->postJson('/api/admin/reward-categories/'.$id.'/reassign', ['target_id' => $id])->assertUnprocessable();
        $this->postJson('/api/admin/reward-categories/'.$id.'/reassign', ['target_id' => 999999])->assertUnprocessable();
        $this->postJson('/api/admin/reward-categories/'.$id.'/reassign', ['target_id' => $target])->assertOk()->assertJsonPath('reassigned', 1);
        $this->assertSame($target, $legacy->fresh()->reward_category_id);
        $this->deleteJson('/api/admin/reward-categories/'.$id)->assertOk();
        $this->putJson('/api/admin/reward-items/'.$legacy->id, ['reward_category_id' => null, 'category' => 'ignored', 'category_id' => 'ignored'])
            ->assertOk()->assertJsonPath('reward_item.category', null)->assertJsonPath('reward_item.category_id', null)
            ->assertJsonPath('reward_item.reward_category', null);
        $this->putJson('/api/admin/reward-items/'.$legacy->id, ['reward_category_id' => 999999])->assertUnprocessable();
        $audit = DB::table('operational_audit_logs')->where('action', 'reward_category_updated')->sole();
        $details = json_decode($audit->details, true);
        $this->assertSame($admin->id, $details['original_actor_id']);
        $this->assertSame('Makanan', $details['before']['name']);
        $this->assertSame('Minuman', $details['after']['name']);
        $this->assertSame(2, DB::table('operational_audit_logs')->where('action', 'reward_category_created')->count());
        $this->assertSame(1, DB::table('operational_audit_logs')->where('action', 'reward_category_deleted')->count());
        $this->assertSame(1, DB::table('operational_audit_logs')->where('action', 'reward_category_reassigned')->count());
    }

    public function test_audit_failure_rolls_back_category_and_reassignment(): void
    {
        $this->asAdmin();
        $id = $this->category();
        $target = $this->category(['name' => 'Hadiah']);
        $item = RewardItem::create(['name' => 'Keep', 'points_cost' => 10, 'reward_category_id' => $id]);
        $audits = DB::table('operational_audit_logs')->count();
        AdminLog::creating(function () { throw new \RuntimeException('Audit unavailable'); });
        try {
            $this->postJson('/api/admin/reward-categories', ['name' => 'Rollback'])->assertStatus(500);
            $this->putJson('/api/admin/reward-categories/'.$id, ['name' => 'Rollback'])->assertStatus(500);
            $this->postJson('/api/admin/reward-categories/'.$id.'/reassign', ['target_id' => $target])->assertStatus(500);
            $this->deleteJson('/api/admin/reward-categories/'.$target)->assertStatus(500);
            $this->assertSame(2, RewardCategory::count());
            $this->assertSame('Makanan', RewardCategory::findOrFail($id)->name);
            $this->assertSame($id, $item->fresh()->reward_category_id);
            $this->assertSame($audits, DB::table('operational_audit_logs')->count());
        } finally {
            AdminLog::flushEventListeners();
        }
    }

    public function test_taxonomy_edits_preserve_admin_access_during_operations_pause(): void
    {
        $actor = $this->asAdmin();
        \App\Support\OpsPause::set(true, $actor, 'admin:'.$actor->id);
        $id = $this->category();
        $this->postJson('/api/admin/reward-items', ['name' => 'Paused catalogue edit', 'points_cost' => 5,
            'reward_category_id' => (string) $id])->assertCreated()->assertJsonPath('reward_item.reward_category_id', $id);
        $item = RewardItem::firstOrFail();
        $this->putJson('/api/admin/reward-items/'.$item->id, ['description' => 'Editable'])->assertOk();
        $this->post('/api/admin/reward-items/'.$item->id, ['_method' => 'PUT', 'reward_category_id' => ''], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('reward_item.category', null)->assertJsonPath('reward_item.reward_category_id', null);
    }

    public function test_legacy_translated_backfill_requires_review_and_is_idempotent(): void
    {
        $items = collect([
            ['category' => 'Makanan', 'category_en' => 'Food', 'category_id' => 'Pangan'],
            ['category' => ' Makanan ', 'category_en' => 'Food', 'category_id' => 'Pangan'],
            ['category' => 'Minuman', 'category_en' => 'Drink'],
            ['category' => 'Minuman', 'category_en' => 'Beverage'],
            ['category' => 'Baucar Kopi', 'category_en' => 'Coffee'],
            ['category' => 'Baucar-Kopi', 'category_en' => 'Coffee'],
        ])->map(fn ($fields) => RewardItem::create($fields + ['name' => 'Legacy', 'points_cost' => 10]));
        $this->artisan('rvm:reward-categories', ['--report' => true])->assertExitCode(0);
        $this->assertSame(0, RewardCategory::count());
        $this->artisan('rvm:reward-categories', ['--apply' => true])->assertExitCode(1);
        // --confirm is the SHA-256 printed by --report, binding review to exact rows and labels.
        $mapping = app(\App\Services\RewardCategories::class)->backfillReport();
        $this->assertCount(2, $mapping['mapping']);
        $this->assertCount(4, $mapping['review']);
        $this->artisan('rvm:reward-categories', ['--report' => true])->expectsOutputToContain($mapping['confirmation'])->assertExitCode(0);
        $this->artisan('rvm:reward-categories', ['--apply' => true, '--confirm' => str_repeat('0', 64)])->assertExitCode(1);
        $items[0]->update(['category_en' => 'Changed after review']);
        $this->artisan('rvm:reward-categories', ['--apply' => true, '--confirm' => $mapping['confirmation']])->assertExitCode(1);
        $this->assertSame(0, RewardCategory::count());
        $items[0]->update(['category_en' => 'Food']);
        $this->artisan('rvm:reward-categories', ['--apply' => true, '--confirm' => $mapping['confirmation']])->assertExitCode(0);
        $this->assertSame(1, RewardCategory::count());
        $this->assertNotNull($items[0]->fresh()->reward_category_id);
        $this->assertSame('Pangan', RewardCategory::firstOrFail()->name_id);
        $this->assertSame($items[0]->fresh()->reward_category_id, $items[1]->fresh()->reward_category_id);
        foreach ([2, 3, 4, 5] as $i) $this->assertNull($items[$i]->fresh()->reward_category_id);
        $this->assertSame('Pangan', DB::table('reward_items')->where('id', $items[0]->id)->value('category_id'));
        $this->artisan('rvm:reward-categories', ['--apply' => true, '--confirm' => $mapping['confirmation']])->assertExitCode(0);
        $this->assertSame(1, DB::table('operational_audit_logs')->where('action', 'reward_categories_backfilled')->count());
        $this->assertSame('system:cli:rvm:reward-categories', DB::table('operational_audit_logs')->where('action', 'reward_categories_backfilled')->value('principal'));
    }
}
