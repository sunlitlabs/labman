<?php

namespace App\Coolify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The few Coolify API calls LabMan makes. The token only needs the read and deploy abilities. */
final class CoolifyClient
{
    /** @throws CoolifyException */
    public function version(): string
    {
        return trim($this->send('get', '/version')->body(), " \n\r\t\"");
    }

    /** @return list<array<string, mixed>> */
    public function list(string $what): array
    {
        $out = $this->send('get', '/'.$what)->json();

        return is_array($out) ? array_values(array_filter($out, 'is_array')) : [];
    }

    /** Start a deployment. @return ?string the deployment's id */
    public function deploy(string $uuid): ?string
    {
        try {
            $response = $this->send('post', '/deploy?uuid='.rawurlencode($uuid));
        } catch (CoolifyException $e) {
            if ($e->status !== 405 && $e->status !== 404) {
                throw $e;
            }
            $response = $this->send('get', '/deploy?uuid='.rawurlencode($uuid)); // older Coolify
        }

        return $response->json('deployments.0.deployment_uuid');
    }

    /** @return array<string, mixed> */
    public function deployment(string $uuid): array
    {
        return (array) $this->send('get', '/deployments/'.rawurlencode($uuid))->json();
    }

    /** @return list<array<string, mixed>> an application's deployments, newest first */
    public function history(string $appUuid, int $take = 10): array
    {
        $out = $this->send('get', '/deployments/applications/'.rawurlencode($appUuid).'?take='.$take)->json();

        return array_values(array_filter((array) ($out['deployments'] ?? $out), 'is_array'));
    }

    private function send(string $method, string $path): Response
    {
        $url = Connection::url();
        $token = Connection::token();
        if ($url === null || $token === null) {
            throw new CoolifyException('Coolify is not connected (or the saved token can no longer be read).');
        }

        try {
            $request = Http::withToken($token)->acceptJson()->timeout(15)->connectTimeout(5)->withOptions(['allow_redirects' => false]);
            if (! Connection::verifyTls()) {
                $request = $request->withoutVerifying();
            }
            $response = $request->{$method}($url.'/api/v1'.$path);
        } catch (ConnectionException) {
            throw new CoolifyException("Could not reach Coolify at {$url}.");
        }

        if (! $response->successful()) {
            $status = $response->status();
            $why = match ($status) {
                401 => 'it did not accept the token.',
                403 => 'the token lacks the needed ability (read and deploy), or API access is restricted by IP.',
                404 => 'it has no such thing (check that API access is enabled).',
                429 => 'it asked us to slow down.',
                default => "it answered {$status}.",
            };
            throw new CoolifyException("Coolify: {$why}", $status, ((int) $response->header('Retry-After')) ?: null);
        }

        return $response;
    }
}
