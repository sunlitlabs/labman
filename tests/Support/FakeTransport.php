<?php

namespace Tests\Support;

use App\Models\Server;
use App\Scripts\Transport;

/** Stands in for SSH: records what would have been sent and answers with canned output. */
final class FakeTransport implements Transport
{
    /** @var list<array{server: string, command: string, stdin: string}> */
    public array $calls = [];

    /** @var array<string, array{0: int, 1: string}> server name => [exit code, output] */
    public array $answers = [];

    public int $defaultExit = 0;

    public string $defaultOutput = "ok\n";

    /** Called after each machine, to let a test act mid-run. @var ?callable */
    public $after = null;

    public static function install(): self
    {
        $fake = new self;
        app()->instance(Transport::class, $fake);

        return $fake;
    }

    public function run(Server $server, string $command, string $stdin, callable $onOutput, int $timeout): int
    {
        $this->calls[] = ['server' => $server->name, 'command' => $command, 'stdin' => $stdin];
        [$exit, $output] = $this->answers[$server->name] ?? [$this->defaultExit, $this->defaultOutput];
        if ($output !== '') {
            $onOutput($output);
        }
        if ($this->after) {
            ($this->after)($server);
        }

        return $exit;
    }
}
