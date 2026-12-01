<?php

namespace App\Console\Commands;

use App\Models\CashOutNotification;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Support\OpsPause;
use App\Support\RecordClass;
use Illuminate\Console\Command;

class OpsPauseCommand extends Command
{
    protected $signature = 'rvm:ops {--pause} {--resume} {--status}';
    protected $description = 'Pause admissions, resume operations, or inspect outstanding drain work';

    public function handle(): int
    {
        if (count(array_filter([$this->option('pause'), $this->option('resume'), $this->option('status')])) !== 1) {
            $this->error('Choose exactly one of --pause, --resume or --status.');
            return self::FAILURE;
        }
        if (!$this->option('status')) {
            OpsPause::set((bool) $this->option('pause'), null, 'system:cli:' . gethostname());
            $this->info($this->option('pause') ? 'Operations paused.' : 'Operations resumed.');
            return self::SUCCESS;
        }

        $counts = fn () => ['real' => 0, 'demo' => 0, 'quarantine' => 0, 'unresolved' => 0];
        $status = ['paused' => OpsPause::active(), 'active_sessions' => $counts(),
            'recently_ended_sessions' => $counts(), 'claimed_cash_outs' => $counts(), 'pending_outbox' => $counts(),
            'suppressed_real_outbox' => 0];
        $cutoff = now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS);
        RecyclingSession::where(function ($q) use ($cutoff) {
            $q->where('status', 'active')->orWhere('ended_at', '>', $cutoff);
        })->chunkById(200, function ($rows) use (&$status) {
            foreach ($rows as $row) {
                $key = $row->status === 'active' ? 'active_sessions' : 'recently_ended_sessions';
                $status[$key][RecordClass::ofSession($row)]++;
            }
        });
        RewardRedemption::whereNotNull('claimed_by')->where('payout_status', 'processing')
            ->chunkById(200, function ($rows) use (&$status) {
                foreach ($rows as $row) $status['claimed_cash_outs'][RecordClass::ofRedemption($row)]++;
            });
        CashOutNotification::with('redemption')->where('status', 'pending')->whereNull('suppressed_at')
            ->chunkById(200, function ($rows) use (&$status) {
                foreach ($rows as $row) {
                    $class = $row->redemption ? RecordClass::ofRedemption($row->redemption) : 'unresolved';
                    $status['pending_outbox'][$class]++;
                }
            });
        CashOutNotification::with('redemption')->whereNotNull('suppressed_at')->whereNull('sent_at')
            ->whereIn('status', ['pending', 'failed'])->chunkById(200, function ($rows) use (&$status) {
                foreach ($rows as $row) {
                    if ($row->redemption && RecordClass::payable($row->redemption)) $status['suppressed_real_outbox']++;
                }
            });
        $this->line(json_encode($status, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
