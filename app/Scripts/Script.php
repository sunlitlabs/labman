<?php

namespace App\Scripts;

/**
 * One script from the scripts repository: what it is (the manifest), the values it takes, and its text.
 *
 * @phpstan-type Param array{name: string, label: string, type: string, required: bool, default: ?string, pattern: ?string, min: ?int, max: ?int, choices: list<string>, help: string}
 */
final class Script
{
    public const KEY = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    public const NAME = '/^[A-Z][A-Z0-9_]{0,39}$/';

    /** Names a script may not take: they would change how the shell or the tools behave. */
    private const RESERVED = ['PATH', 'HOME', 'SHELL', 'IFS', 'USER', 'LOGNAME', 'PWD', 'OLDPWD', 'TERM', 'LANG', 'ENV', 'PS1', 'PS2', 'PS4', 'TMPDIR', 'TZ', 'UID', 'EUID'];

    /** @param list<array<string, mixed>> $params */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $description,
        public readonly string $category,
        public readonly string $shell,
        public readonly bool $sudo,
        public readonly ?string $runAs,
        public readonly bool $changes,
        public readonly bool $dryRun,
        public readonly int $timeout,
        public readonly array $params,
        public readonly string $body,
    ) {}

    /**
     * @param  array<string, mixed>  $m  the parsed script.yml
     *
     * @throws ScriptException
     */
    public static function fromManifest(string $key, array $m, string $body): self
    {
        if (! preg_match(self::KEY, $key)) {
            throw new ScriptException('the folder name may only contain a-z, 0-9 and -');
        }
        foreach (['name', 'description'] as $required) {
            if (! isset($m[$required]) || ! is_string($m[$required]) || trim($m[$required]) === '') {
                throw new ScriptException("script.yml needs a '{$required}'");
            }
        }
        $shell = $m['shell'] ?? 'bash';
        if (! in_array($shell, ['bash', 'sh'], true)) {
            throw new ScriptException("'shell' must be bash or sh");
        }
        foreach (['sudo', 'changes', 'dry_run'] as $flag) {
            if (isset($m[$flag]) && ! is_bool($m[$flag])) {
                throw new ScriptException("'{$flag}' must be true or false");
            }
        }
        $timeout = $m['timeout'] ?? 900;
        if (! is_int($timeout) || $timeout < 5 || $timeout > 7200) {
            throw new ScriptException("'timeout' must be a number of seconds between 5 and 7200");
        }
        if (trim($body) === '') {
            throw new ScriptException('run.sh is empty');
        }

        $params = [];
        $rawParams = $m['params'] ?? [];
        if (! is_array($rawParams) || ($rawParams !== [] && array_is_list($rawParams))) {
            throw new ScriptException("'params' must be a mapping of NAME to its settings");
        }
        foreach ($rawParams as $name => $p) {
            $params[] = self::param((string) $name, is_array($p) ? $p : []);
        }

        $runAs = $m['run_as'] ?? null;
        if ($runAs !== null && (! is_string($runAs) || ! in_array($runAs, array_column($params, 'name'), true))) {
            throw new ScriptException("'run_as' must name one of the parameters");
        }

        return new self(
            $key, trim($m['name']), trim($m['description']), isset($m['category']) ? trim((string) $m['category']) : 'Other', $shell,
            (bool) ($m['sudo'] ?? false), $runAs, (bool) ($m['changes'] ?? true), (bool) ($m['dry_run'] ?? false), $timeout, $params, $body,
        );
    }

    /** @param array<string, mixed> $p @return array<string, mixed> */
    private static function param(string $name, array $p): array
    {
        if (! preg_match(self::NAME, $name) || in_array($name, self::RESERVED, true) || preg_match('/^(LABMAN_|LD_|BASH_|SUDO_)/', $name)) {
            throw new ScriptException("parameter '{$name}' is not allowed as a name (use A-Z, 0-9 and _, and not a name the shell uses)");
        }
        $type = $p['type'] ?? 'string';
        if (! in_array($type, ['string', 'int', 'bool', 'choice'], true)) {
            throw new ScriptException("parameter {$name}: type must be string, int, bool or choice");
        }
        $choices = array_values(array_map('strval', (array) ($p['choices'] ?? [])));
        if ($type === 'choice' && $choices === []) {
            throw new ScriptException("parameter {$name}: a choice needs 'choices'");
        }
        $pattern = isset($p['pattern']) ? (string) $p['pattern'] : null;
        if ($pattern !== null && @preg_match('~'.str_replace('~', '\~', $pattern).'~', '') === false) {
            throw new ScriptException("parameter {$name}: the pattern is not a valid regular expression");
        }
        $default = array_key_exists('default', $p) && $p['default'] !== null ? (is_bool($p['default']) ? ($p['default'] ? '1' : '0') : (string) $p['default']) : null;

        return [
            'name' => $name, 'label' => (string) ($p['label'] ?? $name), 'type' => $type, 'required' => (bool) ($p['required'] ?? false),
            'default' => $default, 'pattern' => $pattern,
            'min' => isset($p['min']) ? (int) $p['min'] : null, 'max' => isset($p['max']) ? (int) $p['max'] : null,
            'choices' => $choices, 'help' => (string) ($p['help'] ?? ''),
        ];
    }

    public function sha(): string
    {
        return hash('sha256', $this->body);
    }

    /** What a run stores of the manifest: how to run it. @return array<string, mixed> */
    public function options(): array
    {
        return ['shell' => $this->shell, 'sudo' => $this->sudo, 'run_as' => $this->runAs, 'timeout' => $this->timeout, 'changes' => $this->changes, 'dry_run' => $this->dryRun];
    }

    /** For lists and MCP. @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'key' => $this->key, 'name' => $this->name, 'description' => $this->description, 'category' => $this->category,
            'changes' => $this->changes, 'dry_run' => $this->dryRun, 'sudo' => $this->sudo, 'run_as' => $this->runAs, 'timeout' => $this->timeout,
            'params' => array_map(fn ($p) => array_filter($p, fn ($v) => $v !== null && $v !== [] && $v !== ''), $this->params),
        ];
    }
}
