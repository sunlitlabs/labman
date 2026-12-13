<?php

namespace App\Console\Commands;

use App\Coolify\Connection;
use App\Coolify\Deployer;
use App\Models\TrackedApp;
use App\Support\Settings;
use Illuminate\Console\Command;
use Throwable;

class DeployWatchCommand extends Command
{
    protected $signature = 'labman:deploy-watch {--once : Run a single round and exit}';

    protected $description = 'Resident loop: watches the tracked Coolify apps and deploys new commits of the automatic ones';

    private bool $stop = false;

    public function handle(): int
    {
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            foreach ([SIGTERM, SIGINT] as $signal) {
                pcntl_signal($signal, fn () => $this->stop = true);
            }
        }
        if (\App\Node\Mode::isNode()) {
            return self::SUCCESS;
        }

        try {
            if (Connection::exists()) {
                Deployer::reconcile();
            }
        } catch (Throwable $e) {
            report($e);
        }

        do {
            try {
                if (Connection::exists()) {
                    TrackedApp::query()->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))->get()
                        ->each(fn (TrackedApp $app) => $this->stop ?: Deployer::check($app));
                }
            } catch (Throwable $e) {
                report($e); // a failed round must never end the loop
            }

            if ($this->option('once')) {
                break;
            }
            Settings::flush();
            for ($i = 0; $i < 10 && ! $this->stop; $i++) {
                usleep(200_000);
            }
        } while (! $this->stop);

        return self::SUCCESS;
    }
}
