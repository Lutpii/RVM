<?php
namespace App\Console\Commands;

use App\Services\BinAlerts;
use Illuminate\Console\Command;

class SendBinAlerts extends Command
{
    protected $signature='rvm:bin-alerts';
    protected $description='Reconcile capacity episodes and deliver due Telegram alerts';

    public function handle(BinAlerts $alerts): int
    {
        $machines=$alerts->reconcileExisting();
        $sent=$alerts->sendDue();
        $this->info("Reconciled {$machines} machines; sent {$sent} deliveries.");
        return self::SUCCESS;
    }
}
