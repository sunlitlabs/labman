<?php

namespace App\Coolify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Reads branch heads from GitHub. Needs only read access to Contents. */
final class GitHubClient
{
    private const BASE = 'https://api.github.com';

    /**
     * The branch's newest commit, or null when it has not changed since $etag (which costs nothing against the limit).
     *
     * @return ?array{sha: string, message: string, etag: ?string}
     */
    public function head(string $repository, string $branch, ?string $etag = null): ?array
    {
        $response = $this->get('/repos/'.$repository.'/commits/'.str_replace('%2F', '/', rawurlencode($branch)), $etag);
        if ($response->status() === 304) {
            return null;
        }

        return ['sha' => (string) $response->json('sha'), 'message' => self::firstLine((string) $response->json('commit.message')), 'etag' => $response->header('ETag') ?: null];
    }

    /**
     * The commits on $head that $base does not have, newest first.
     *
     * @return array{count: int, commits: list<array{sha: string, message: string}>}
     */
    public function between(string $repository, string $base, string $head): array
    {
        $response = $this->get('/repos/'.$repository.'/compare/'.rawurlencode($base).'...'.rawurlencode($head));
        $commits = array_reverse((array) $response->json('commits'));

        return [
            'count' => (int) ($response->json('ahead_by') ?? count($commits)),
            'commits' => array_map(fn ($c) => ['sha' => (string) ($c['sha'] ?? ''), 'message' => self::firstLine((string) ($c['commit']['message'] ?? ''))], array_slice($commits, 0, 20)),
        ];
    }

    private static function firstLine(string $message): string
    {
        return mb_substr(trim(strtok($message, "\n") ?: ''), 0, 200);
    }

    private function get(string $path, ?string $etag = null): Response
    {
        $token = Connection::githubToken() ?? throw new CoolifyException('No GitHub token is saved, so LabMan cannot look at the branches.');

        try {
            $request = Http::withToken($token)->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'LabMan'] + ($etag ? ['If-None-Match' => $etag] : []))->timeout(15)->connectTimeout(5);
            $response = $request->get(self::BASE.$path);
        } catch (ConnectionException) {
            throw new CoolifyException('Could not reach GitHub.');
        }

        if ($response->status() === 304 || $response->successful()) {
            return $response;
        }

        $status = $response->status();
        if ($status === 429 || ($status === 403 && $response->header('X-RateLimit-Remaining') === '0')) {
            $wait = (int) $response->header('Retry-After') ?: max(60, (int) $response->header('X-RateLimit-Reset') - now()->getTimestamp());
            throw new CoolifyException('GitHub rate limit reached; checking again later.', $status, $wait);
        }
        throw new CoolifyException(match ($status) {
            401 => 'GitHub did not accept the token.',
            403, 404 => 'GitHub cannot show that repository or branch to this token.',
            default => "GitHub answered {$status}.",
        }, $status);
    }
}
