<?php

namespace App\Scripts;

/** Checks the values given for a script against its manifest. Nothing unchecked ever reaches a machine. */
final class Params
{
    public const USER = '/^[a-z_][a-z0-9_-]{0,31}$/';

    /**
     * @param  array<string, mixed>  $input  NAME => value, as typed (a missing name takes its default)
     * @return array<string, string> NAME => value to export; empty optional values are left out
     *
     * @throws ScriptException
     */
    public static function validate(Script $script, array $input): array
    {
        $known = array_column($script->params, null, 'name');
        if ($unknown = array_diff(array_keys($input), array_keys($known))) {
            throw new ScriptException('"'.$script->name.'" does not take: '.implode(', ', $unknown).'. It takes: '.($known ? implode(', ', array_keys($known)) : 'nothing').'.');
        }

        $values = [];
        $errors = [];
        foreach ($script->params as $p) {
            $name = $p['name'];
            $raw = array_key_exists($name, $input) ? $input[$name] : $p['default'];

            try {
                $value = self::one($p, $raw);
            } catch (ScriptException $e) {
                $errors[] = $p['label'].': '.$e->getMessage();

                continue;
            }
            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        if ($script->runAs !== null && $errors === []) {
            $user = $values[$script->runAs] ?? '';
            if (! preg_match(self::USER, $user)) {
                $errors[] = "{$script->runAs}: must be a user name (lower-case letters, digits, _ and -)";
            }
        }

        if ($errors) {
            throw new ScriptException(implode(' ', $errors));
        }

        return $values;
    }

    /** @param array<string, mixed> $p */
    private static function one(array $p, mixed $raw): ?string
    {
        if ($p['type'] === 'bool') {
            return filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        if ($raw === null || (is_string($raw) && trim($raw) === '') || $raw === false) {
            if ($p['required']) {
                throw new ScriptException('is required.');
            }

            return null;
        }
        if (! is_scalar($raw)) {
            throw new ScriptException('must be a single value.');
        }
        $value = trim((string) $raw);

        if (strlen($value) > 500 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new ScriptException('must be one line of at most 500 characters.');
        }

        return match ($p['type']) {
            'int' => self::int($p, $value),
            'choice' => in_array($value, $p['choices'], true) ? $value : throw new ScriptException('must be one of: '.implode(', ', $p['choices']).'.'),
            default => self::string($p, $value),
        };
    }

    /** @param array<string, mixed> $p */
    private static function int(array $p, string $value): string
    {
        if (! preg_match('/^-?\d{1,12}$/', $value)) {
            throw new ScriptException('must be a whole number.');
        }
        $n = (int) $value;
        if (($p['min'] !== null && $n < $p['min']) || ($p['max'] !== null && $n > $p['max'])) {
            throw new ScriptException('must be between '.($p['min'] ?? 'any').' and '.($p['max'] ?? 'any').'.');
        }

        return (string) $n;
    }

    /** @param array<string, mixed> $p */
    private static function string(array $p, string $value): string
    {
        if ($p['pattern'] !== null && ! preg_match('~'.str_replace('~', '\~', $p['pattern']).'~', $value)) {
            throw new ScriptException('is not in the expected form.');
        }

        return $value;
    }
}
