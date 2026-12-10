<?php

namespace App\Machine;

/** Parsing and checking an SSH public key, so only a well-formed single key ever reaches authorized_keys. */
final class PublicKey
{
    public const TYPES = [
        'ssh-ed25519', 'ssh-rsa', 'ecdsa-sha2-nistp256', 'ecdsa-sha2-nistp384', 'ecdsa-sha2-nistp521',
        'sk-ssh-ed25519@openssh.com', 'sk-ecdsa-sha2-nistp256@openssh.com',
    ];

    /**
     * One public key line ("ssh-ed25519 AAAA… comment") as its parts.
     *
     * @return array{type: string, data: string, label: ?string, fingerprint: string}
     *
     * @throws \InvalidArgumentException
     */
    public static function parse(string $line): array
    {
        $line = trim($line);
        if ($line === '' || strlen($line) > 2000 || preg_match('/[\r\n\x00]/', $line)) {
            throw new \InvalidArgumentException('A public key is one line: its type, the key and an optional comment.');
        }

        $parts = preg_split('/\s+/', $line, 3);
        $type = $parts[0];
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("'".mb_substr($type, 0, 40)."' is not a key type LabMan accepts. Paste the .pub file's single line (it starts with ssh-ed25519, ssh-rsa or ecdsa-…); keys with options in front are refused.");
        }
        $data = $parts[1] ?? '';
        $raw = base64_decode($data, true);
        if ($data === '' || $raw === false || strlen($raw) < 20) {
            throw new \InvalidArgumentException('The key itself is missing or not valid base64.');
        }
        // The key blob starts with its own type name: that must agree with the label in front of it.
        $len = strlen($type);
        if (substr($raw, 0, 4) !== pack('N', $len) || substr($raw, 4, $len) !== $type) {
            throw new \InvalidArgumentException('The key does not match its type, so it was probably cut short.');
        }

        $label = isset($parts[2]) ? trim((string) preg_replace('/[^A-Za-z0-9 ._@+=:-]/', '', $parts[2])) : null;

        return [
            'type' => $type, 'data' => $data, 'label' => $label !== null && $label !== '' ? mb_substr($label, 0, 100) : null,
            'fingerprint' => 'SHA256:'.rtrim(base64_encode(hash('sha256', $raw, true)), '='),
        ];
    }

    /** The fingerprint of a public key line, or null when it does not parse. */
    public static function fingerprintOf(string $line): ?string
    {
        try {
            return self::parse($line)['fingerprint'];
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Many keys, one per line (blank lines and #comments are skipped).
     *
     * @return list<array{type: string, data: string, label: ?string, fingerprint: string}>
     *
     * @throws \InvalidArgumentException naming the line that failed
     */
    public static function parseMany(string $text): array
    {
        $keys = [];
        $seen = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            try {
                $key = self::parse($line);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException('Key on line '.($i + 1).': '.$e->getMessage());
            }
            if (! isset($seen[$key['fingerprint']])) {
                $seen[$key['fingerprint']] = true;
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
