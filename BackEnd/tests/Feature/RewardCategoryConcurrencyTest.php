<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RewardCategoryAdminController;
use App\Models\{RewardCategory, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class RewardCategoryConcurrencyTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    public function test_concurrent_store_uses_committed_slug_for_reuse_or_conflict(): void
    {
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertContains(DB::connection()->getDatabaseName(), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
        $admins = collect([1, 2])->map(fn ($n) => User::create(['name' => 'Admin '.$n,
            'email' => 'category-admin-'.$n.'@test.local', 'role' => 'admin', 'is_verified' => true]));
        $store = function (User $actor, array $input) {
            $request = Request::create('/api/admin/reward-categories', 'POST', $input);
            $request->setUserResolver(fn () => $actor);
            return app(RewardCategoryAdminController::class)->store($request);
        };
        // This is the project's two-connection TiDB stale-snapshot race harness:
        // the peer commits after our snapshot, before our locking/current reads.
        foreach ([false, true] as $conflict) {
            $name = $conflict ? 'Minuman' : 'Makanan';
            $peerId = null;
            $this->afterStaleSnapshot(function ($peer) use ($admins, $store, $name, &$peerId) {
                $original = DB::getDefaultConnection();
                DB::setDefaultConnection($peer->getName());
                try {
                    $response = $store($admins[0], ['name' => $name, 'name_en' => 'Shared']);
                    $this->assertSame(201, $response->getStatusCode());
                    $peerId = $response->getData(true)['category']['id'];
                } finally { DB::setDefaultConnection($original); }
            }, function () use ($admins, $store, $name, $conflict, &$peerId) {
                try {
                    $response = $store($admins[1], ['name' => mb_strtoupper($name), 'name_en' => $conflict ? 'Different' : 'Shared']);
                    $this->assertFalse($conflict, 'Conflicting translations must not overwrite or reuse.');
                    $this->assertSame(200, $response->getStatusCode());
                    $this->assertSame($peerId, $response->getData(true)['category']['id']);
                } catch (HttpException $e) {
                    $this->assertTrue($conflict);
                    $this->assertSame(409, $e->getStatusCode());
                }
            });
            $this->assertSame(1, RewardCategory::where('name', $name)->count());
            $this->assertSame('Shared', RewardCategory::findOrFail($peerId)->name_en);
        }
        $this->assertSame(2, DB::table('operational_audit_logs')->where('action', 'reward_category_created')->count());
    }

    public function test_delete_sees_reference_committed_after_snapshot(): void
    {
        $actor = User::create(['name' => 'Admin', 'email' => 'delete-category@test.local', 'role' => 'admin', 'is_verified' => true]);
        $category = RewardCategory::create(['name' => 'Kopi', 'slug' => 'kopi']);
        $item = \App\Models\RewardItem::create(['name' => 'Coffee', 'points_cost' => 5]);
        $request = Request::create('/api/admin/reward-categories/'.$category->id, 'DELETE');
        $request->setUserResolver(fn () => $actor);
        $this->afterStaleSnapshot(function ($peer) use ($item, $category) {
            $peer->table('reward_items')->where('id', $item->id)->update(['reward_category_id' => $category->id]);
        }, function () use ($request, $category) {
            try {
                app(RewardCategoryAdminController::class)->destroy($request, $category->id);
                $this->fail('A currently referenced category must return a conflict.');
            } catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        });
        $this->assertSame($category->id, $item->fresh()->reward_category_id);
        $this->assertNotNull($category->fresh());
        $this->assertSame(0, DB::table('operational_audit_logs')->where('action', 'reward_category_deleted')->count());
    }
}
