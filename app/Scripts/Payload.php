<?php

namespace App\Scripts;

/**
 * What goes over SSH for one machine: the command that starts a shell, and the script text sent to it on standard input.
 * Values are never spliced into a command line: they become quoted `export` lines inside the script text, and the
 * script is parked in a temporary file first so that a command reading standard input cannot swallow the rest of it.
 */
final class Payload
{
    /**
     * @param  array{shell: string, sudo: bool, run_as?: ?string}  $options
     * @param  array<string, string>  $env  NAME => value (already validated)
     * @param  array{run_id: int, host: string, script: string, dry_run: bool}  $meta
     * @return array{command: string, stdin: string}
     */
    public static function build(array $options, string $body, array $env, array $meta): array
    {
        $shell = $options['shell'] === 'sh' ? 'sh' : 'bash';
        $runAs = $options['run_as'] ?? null;

        $inner = "set -eu\n".($shell === 'bash' ? "set -o pipefail\n" : '');
        foreach (['LABMAN_RUN_ID' => (string) $meta['run_id'], 'LABMAN_HOST' => $meta['host'], 'LABMAN_SCRIPT' => $meta['script'], 'LABMAN_DRY_RUN' => $meta['dry_run'] ? '1' : '0'] + $env as $name => $value) {
            $inner .= 'export '.$name.'='.self::quote($value)."\n";
        }
        $inner .= $body;
        if (! str_ends_with($inner, "\n")) {
            $inner .= "\n";
        }

        do {
            $token = 'LABMAN_END_'.bin2hex(random_bytes(8));
        } while (str_contains($inner, $token));

        $stdin = "set -eu\n"
            .'LABMAN_F=$(mktemp "${TMPDIR:-/tmp}/labman.XXXXXXXX")'."\n"
            .'trap \'rm -f "$LABMAN_F"\' EXIT'."\n"
            ."cat >\"\$LABMAN_F\" <<'{$token}'\n"
            .$inner
            ."{$token}\n"
            .$shell.' "$LABMAN_F" </dev/null'."\n";

        $prefix = '';
        if ($runAs !== null && $runAs !== '') {
            if (! preg_match(Params::USER, $env[$runAs] ?? '')) {
                throw new ScriptException('The user to run as is not a valid user name.');
            }
            $prefix = 'sudo -n -u '.$env[$runAs].' ';
        } elseif ($options['sudo']) {
            $prefix = 'sudo -n ';
        }

        return ['command' => $prefix.'sh -s', 'stdin' => $stdin];
    }

    /** A value as one single-quoted shell word. */
    public static function quote(string $value): string
    {
        return "'".str_replace("'", "'\\''", $value)."'";
    }
}
