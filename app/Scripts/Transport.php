<?php

namespace App\Scripts;

use App\Models\Server;

/** How a command reaches a machine. SSH in production; replaced by a fake in tests. */
interface Transport
{
    /**
     * Run a command on the machine with the given standard input, handing every piece of output to $onOutput. When
     * $onOutput returns false the command is stopped.
     *
     * @param  callable(string): bool  $onOutput
     * @return int the command's exit code (255 when the connection itself failed, 124 on a timeout)
     */
    public function run(Server $server, string $command, string $stdin, callable $onOutput, int $timeout): int;
}
