<?php

namespace App\Console\Commands;

use App\Models\{RewardCategory, RewardItem};
use App\Services\RewardCategories;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RewardCategoriesBackfill extends Command
{
    protected $signature = 'rvm:reward-categories {--report : Print the exact mapping and its confirmation hash} {--apply : Apply a reviewed mapping} {--confirm= : SHA-256 from the reviewed report}';
    protected $description = 'Review and link unambiguous legacy reward category labels; never change voucher snapshots';

    public function handle(RewardCategories $categories): int
    {
        if ((bool) $this->option('report') === (bool) $this->option('apply')) {
            $this->error('Choose --report or --apply --confirm=<reviewed SHA-256>.');
            return self::FAILURE;
        }
        if ($this->option('report')) {
            $this->line(json_encode($categories->backfillReport(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        }
        $confirmation = (string) $this->option('confirm');
        if (!preg_match('/^[a-f0-9]{64}$/D', $confirmation)) {
            $this->error('A reviewed report SHA-256 is required.');
            return self::FAILURE;
        }
        return DB::transaction(function () use ($categories, $confirmation) {
            RewardCategories::lockWrites();
            $done = DB::table('operational_audit_logs')->where('action', 'reward_categories_backfilled')
                ->where('details->confirmation', $confirmation)->lockForUpdate()->first();
            if ($done) {
                $this->info('Already applied; no changes.');
                return self::SUCCESS;
            }
            $report = $categories->backfillReport(true);
            if (!hash_equals($report['confirmation'], $confirmation)) {
                $this->error('Mapping changed or confirmation mismatched. Review a new --report.');
                return self::FAILURE;
            }
            if (!$report['mapping']) {
                $this->info('Nothing to link; review conflicts separately.');
                return self::SUCCESS;
            }
            $effects = [];
            foreach ($report['mapping'] as $row) {
                $category = RewardCategory::firstOrCreate(['slug' => $row['labels']['slug']], $row['labels']);
                RewardItem::whereKey($row['item_id'])->update(['reward_category_id' => $category->id]);
                $effects[] = $row + ['linked_category_id' => $category->id];
            }
            DB::table('operational_audit_logs')->insert(['principal' => 'system:cli:rvm:reward-categories', 'actor_id' => null,
                'action' => 'reward_categories_backfilled', 'created_at' => now(),
                'details' => json_encode(['confirmation' => $confirmation, 'mapping' => $effects, 'review' => $report['review']], JSON_THROW_ON_ERROR)]);
            $this->info('Linked '.count($effects).' items; '.count($report['review']).' require review.');
            return self::SUCCESS;
        }, 3);
    }
}
