<?php

namespace App\Coolify;

use App\Models\Deployment;
use App\Models\TrackedApp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Watching tracked apps and deploying them. The rules: a commit is deployed once; nothing is queued while a deployment
 * runs, and afterwards only the newest commit goes out; a failed commit is not retried by itself; importing an app
 * never deploys anything; manual apps never deploy by themselves.
 */
final class Deployer
{
    public const REPOSITORY = '/^[A-Za-z0-9_.-]{1,100}\/[A-Za-z0-9_.-]{1,100}$/';

    public const BRANCH = '/^(?!-)(?!.*\.\.)[A-Za-z0-9._\/-]{1,200}$/';

    /** git@github.com:org/repo.git, https://github.com/org/repo and org/repo are the same repository. */
    public static function repository(string $value): ?string
    {
        $v = trim($value);
        $v = (string) preg_replace('#^(?:ssh://)?git@github\.com[:/]|^https?://github\.com/#i', '', $v);
        $v = (string) preg_replace('#\.git$|/$#', '', $v);

        return preg_match(self::REPOSITORY, $v) ? $v : null;
    }

    /**
     * Start tracking an application. What Coolify last deployed is recorded and nothing is deployed.
     *
     * @throws CoolifyException
     */
    public static function track(string $uuid, string $name, string $repository, string $branch): TrackedApp
    {
        $repo = self::repository($repository) ?? throw new CoolifyException('The repository must be a GitHub repository, such as org/name.');
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $uuid)) {
            throw new CoolifyException('That is not a Coolify application id.');
        }
        if (! preg_match(self::BRANCH, $branch)) {
            throw new CoolifyException('That is not a branch name.');
        }
        if (TrackedApp::query()->where('uuid', $uuid)->exists()) {
            throw new CoolifyException('That application is already tracked.');
        }

        $last = collect(app(CoolifyClient::class)->history($uuid, 10))->first(fn ($d) => ($d['status'] ?? '') === 'finished' && self::sha($d['commit'] ?? null));

        $app = TrackedApp::create(['uuid' => $uuid, 'name' => mb_substr(trim($name) !== '' ? trim($name) : $repo, 0, 150), 'repository' => $repo, 'branch' => $branch, 'deployed_commit' => $last['commit'] ?? null]);
        if ($last) {
            $app->deployments()->create([
                'commit' => $last['commit'], 'message' => mb_substr((string) ($last['commit_message'] ?? ''), 0, 300) ?: null, 'trigger' => 'imported from Coolify',
                'coolify_uuid' => $last['deployment_uuid'] ?? null, 'status' => 'finished', 'url' => self::link($last['deployment_url'] ?? null),
                'started_at' => self::utc($last['created_at'] ?? null), 'finished_at' => self::utc($last['finished_at'] ?? null),
            ]);
        }
        self::look($app);

        return $app->refresh();
    }

    /** Coolify's timestamp as UTC: an offset would otherwise be dropped on save, not converted. */
    private static function utc(mixed $time): ?CarbonImmutable
    {
        return is_string($time) && $time !== '' && strtotime($time) !== false ? CarbonImmutable::parse($time, 'UTC')->utc() : null;
    }

    /**
     * Change the branch or the mode. Turning automatic mode on for an app that is behind needs $confirmed, because it
     * deploys straight away.
     *
     * @throws CoolifyException
     */
    public static function change(TrackedApp $app, ?string $mode, ?string $branch, bool $confirmed = false): void
    {
        if ($branch !== null && $branch !== $app->branch) {
            if (! preg_match(self::BRANCH, $branch)) {
                throw new CoolifyException('That is not a branch name.');
            }
            // A new branch is looked at afresh, and never deploys by itself without being asked again.
            $app->update(['branch' => $branch, 'etag' => null, 'latest_commit' => null, 'latest_message' => null, 'waiting' => 0, 'waiting_commits' => null, 'mode' => 'manual']);
            self::look($app);
        }
        if ($mode === null || $mode === $app->mode) {
            return;
        }
        if (! in_array($mode, ['auto', 'manual'], true)) {
            throw new CoolifyException('The mode is auto or manual.');
        }
        if ($mode === 'auto' && ! $confirmed && ($app->behind() || $app->latest_commit === null)) {
            throw new CoolifyException($app->latest_commit === null
                ? 'LabMan has not been able to look at the branch yet. Confirm to turn automatic mode on anyway.'
                : "{$app->name} is behind: turning automatic mode on will deploy the newest commit now. Confirm to do that.");
        }
        $app->update(['mode' => $mode, 'next_check_at' => null]);
    }

    /** One round for one app: follow a running deployment, look at the branch, and deploy if that is due. */
    public static function check(TrackedApp $app): void
    {
        Cache::lock('deploy:'.$app->id, 60)->get(function () use ($app) {
            $app->refresh();
            try {
                self::follow($app);
                self::lookOrFail($app);
                $app->forceFill(['error' => null, 'failures' => 0, 'checked_at' => now(), 'next_check_at' => now()->addSeconds(Connection::interval())])->save();

                // Once per commit: any record of this commit (finished, failed, running) means it is not sent again.
                if ($app->mode === 'auto' && $app->behind() && $app->running() === null && ! $app->deployments()->where('commit', $app->latest_commit)->exists()) {
                    self::send($app, 'auto');
                }
            } catch (CoolifyException $e) {
                self::backOff($app, $e);
            }
        });
    }

    /**
     * Deploy the newest commit now, because a person (or an AI client with their approval) asked.
     *
     * @throws CoolifyException
     */
    public static function deploy(TrackedApp $app, string $who): Deployment
    {
        $lock = Cache::lock('deploy:'.$app->id, 60);
        if (! $lock->get()) {
            throw new CoolifyException('LabMan is checking this app right now. Try again in a moment.');
        }
        try {
            $app->refresh();
            self::follow($app);
            if ($app->running()) {
                throw new CoolifyException('A deployment of this app is still running.');
            }
            self::lookOrFail($app);

            return self::send($app, $who);
        } finally {
            $lock->release();
        }
    }

    /**
     * Ask Coolify about a running deployment now, for someone watching it. At most once every two seconds per app, and
     * never while the watcher is busy with it. A problem is left to the watcher to report and back off from.
     */
    public static function watch(TrackedApp $app): void
    {
        if ($app->running() === null || ! Cache::add('deploy-watch:'.$app->id, true, 2)) {
            return;
        }
        Cache::lock('deploy:'.$app->id, 60)->get(function () use ($app) {
            try {
                $app->refresh();
                self::follow($app);
            } catch (CoolifyException) {
                // the page keeps showing what was last heard
            }
        });
    }

    /** Settle deployments left unfinished by a restart (LabMan deploying itself restarts it mid-deploy). */
    public static function reconcile(): void
    {
        foreach (TrackedApp::query()->get() as $app) {
            try {
                Cache::lock('deploy:'.$app->id)->forceRelease();
                self::follow($app);
            } catch (CoolifyException $e) {
                self::backOff($app, $e);
            }
        }
    }

    private static function send(TrackedApp $app, string $who): Deployment
    {
        $commit = $app->latest_commit ?? throw new CoolifyException('LabMan does not know the newest commit of this branch yet.');
        // Recorded before Coolify is asked, so a crash in between can never send the same commit twice.
        $d = $app->deployments()->create(['commit' => $commit, 'message' => $app->latest_message, 'trigger' => mb_substr($who, 0, 150), 'status' => 'queued', 'started_at' => now()]);

        try {
            $id = app(CoolifyClient::class)->deploy($app->uuid);
        } catch (CoolifyException $e) {
            if ($e->status === 429) {
                $d->delete(); // Coolify's queue is full: nothing was started, so it may be asked again later
            } else {
                $d->update(['status' => 'failed', 'finished_at' => now()]);
            }
            throw $e;
        }
        $d->update(['coolify_uuid' => $id]);

        return $d;
    }

    /** Ask Coolify how the running deployment is doing. */
    private static function follow(TrackedApp $app): void
    {
        $d = $app->running();
        if ($d === null) {
            return;
        }
        if ($d->coolify_uuid === null) {
            // LabMan stopped between asking and hearing back: find it in Coolify's history, else call it failed.
            $found = collect(app(CoolifyClient::class)->history($app->uuid, 10))->first(fn ($x) => ($x['commit'] ?? null) === $d->commit);
            if ($found === null) {
                if ($d->started_at?->lt(now()->subMinutes(2))) {
                    $d->update(['status' => 'failed', 'finished_at' => now()]);
                }

                return;
            }
            $d->update(['coolify_uuid' => $found['deployment_uuid'] ?? null]);
            if ($d->coolify_uuid === null) {
                return;
            }
        }

        $seen = app(CoolifyClient::class)->deployment($d->coolify_uuid);
        $status = (string) ($seen['status'] ?? '');
        if ($status === '') {
            return;
        }
        // Coolify builds the branch head at that moment, which may be newer than the commit that prompted it.
        $commit = self::sha($seen['commit'] ?? null) ? $seen['commit'] : $d->commit;
        $done = ! in_array($status, Deployment::ACTIVE, true);
        $d->update([
            'status' => mb_substr($status, 0, 20), 'commit' => $commit, 'url' => self::link($seen['deployment_url'] ?? null) ?? $d->url,
            'finished_at' => $done ? now() : null,
        ]);
        if ($status === 'finished') {
            $app->update(['deployed_commit' => $commit, 'waiting' => 0, 'waiting_commits' => null, 'etag' => null]);
        }
    }

    /** Look at the branch without letting a problem stop the caller; the page shows why it failed. */
    private static function look(TrackedApp $app): void
    {
        try {
            self::lookOrFail($app);
            $app->forceFill(['error' => null, 'checked_at' => now()])->save();
        } catch (CoolifyException $e) {
            self::backOff($app, $e);
        }
    }

    private static function lookOrFail(TrackedApp $app): void
    {
        $head = app(GitHubClient::class)->head($app->repository, $app->branch, $app->etag);
        if ($head === null || ! self::sha($head['sha'])) {
            return; // unchanged since last time
        }

        $waiting = ['count' => 0, 'commits' => []];
        if ($app->deployed_commit !== null && $head['sha'] !== $app->deployed_commit) {
            try {
                $waiting = app(GitHubClient::class)->between($app->repository, $app->deployed_commit, $head['sha']);
            } catch (CoolifyException) {
                // the deployed commit may be gone after a force push; the newest one is still known
                $waiting = ['count' => 1, 'commits' => [['sha' => $head['sha'], 'message' => $head['message']]]];
            }
        }

        $app->update(['latest_commit' => $head['sha'], 'latest_message' => $head['message'], 'etag' => $head['etag'], 'waiting' => $waiting['count'], 'waiting_commits' => $waiting['commits']]);
    }

    /** Wait longer after each failure (or as long as the server asked), and say why on the page. */
    private static function backOff(TrackedApp $app, CoolifyException $e): void
    {
        $failures = min(10, $app->failures + 1);
        $wait = $e->retryAfter ?? min(900, Connection::interval() * (2 ** $failures));
        $app->forceFill(['error' => mb_substr($e->getMessage(), 0, 500), 'failures' => $failures, 'checked_at' => now(), 'next_check_at' => now()->addSeconds($wait)])->save();
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{7,64}$/i', $value) === 1;
    }

    /** A link to show, built only from an http(s) URL or a path on the connected Coolify. */
    private static function link(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        if (str_starts_with($url, '/')) {
            $url = Connection::url().$url;
        }

        return preg_match('#^https?://#i', $url) ? mb_substr($url, 0, 500) : null;
    }
}
