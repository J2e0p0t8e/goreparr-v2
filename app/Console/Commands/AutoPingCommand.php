<?php

namespace App\Console\Commands;

use App\Services\AutoPingService;
use Illuminate\Console\Command;

class AutoPingCommand extends Command
{
    protected $signature = 'app:auto-ping
                            {--loop : Keep running in a loop (for Render keep-alive worker)}
                            {--interval= : Override interval in seconds (default from config)}';

    protected $description = 'Ping public Render URLs to prevent free-tier sleep';

    public function handle(AutoPingService $autoPing): int
    {
        if (!config('goreparr.auto_ping.enabled', true)) {
            $this->info('Auto-ping désactivé via AUTO_PING_ENABLED=false.');
            return self::SUCCESS;
        }

        $interval = max(60, (int) ($this->option('interval') ?: config('goreparr.auto_ping.interval_seconds', 600)));

        do {
            $result = $autoPing->pingAll();

            foreach ($result['targets'] as $target) {
                $statusText = $target['ok']
                    ? "<info>OK ({$target['status']}) {$target['latency_ms']}ms</info>"
                    : "<error>FAIL ({$target['error']})</error>";
                $this->line("[{$result['ran_at']}] [{$target['service']}] {$target['url']} -> {$statusText}");
            }

            if ($this->option('loop')) {
                sleep($interval);
            }
        } while ($this->option('loop'));

        return self::SUCCESS;
    }
}
