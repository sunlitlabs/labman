<?php

namespace App\Console\Commands;

use App\Models\ScriptRun;
use App\Scripts\Runner;
use Illuminate\Console\Command;

/** Carries out one queued run. Started detached by the web request that made the run. */
class RunCommand extends Command
{
    protected $signature = 'labman:run {run : the run id}';

    protected $description = 'Carry out a queued script or machine-users run';

    public function handle(): int
    {
        @set_time_limit(0);
        $run = ScriptRun::find((int) $this->argument('run'));

        if ($run === null) {
            $this->error('There is no such run.');

            return self::FAILURE;
        }

        Runner::execute($run);

        return self::SUCCESS;
    }
}
