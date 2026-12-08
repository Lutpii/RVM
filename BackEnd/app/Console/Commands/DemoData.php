<?php
// BackEnd/app/Console/Commands/DemoData.php
namespace App\Console\Commands;

use App\Services\DemoDataGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DemoData extends Command
{
    protected $signature = 'rvm:demo-data {--days=30} {--seed=} {--purge} {--run-key=}
        {--no-admin-logs : Do not write simulated admin audit entries}
        {--continuous : Scheduled mode: fixed run key, keep days earlier runs already filled}';
    protected $description = 'Generate (or --purge) realistic demo data for presentations';

    public function handle(DemoDataGenerator $generator): int
    {
        $this->info('Target DB: ' . config('database.connections.mysql.host') . '/' . config('database.connections.mysql.database'));

        try {
            if ($this->option('purge')) {
                $summary = $generator->purge();
            } else {
                $seed = $this->option('seed');
                $continuous = (bool) $this->option('continuous');
                $summary = $generator->generate((int) $this->option('days'), now(), $seed === null ? null : (int) $seed,
                    $this->option('run-key') ?? ($continuous ? 'scheduled' : null),
                    ['admin_logs' => !$this->option('no-admin-logs'), 'continuous' => $continuous]);
                if ($summary['admin_logs'] === 0 && !$this->option('no-admin-logs')) {
                    $this->warn('No admin logs written (no admin user exists, or the days were already filled).');
                }
            }

        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->error(__('messages.demo_generator_failed', ['reason' => $e->getMessage()]));
            return self::FAILURE;
        }
        if ($summary['booth_skipped'] ?? false) $this->warn(__('messages.platform_booth_skipped'));

        $this->table(['key', 'value'], collect($summary)->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'yes' : 'no') : $v])->values()->all());

        foreach (['real', 'demo'] as $scope) {
            Cache::forget("admin:dashboard:stats:{$scope}:v2");
            Cache::forget("admin:dashboard:chart-data:{$scope}:v2");
        }

        return self::SUCCESS;
    }
}
