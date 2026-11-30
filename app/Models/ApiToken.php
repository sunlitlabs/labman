<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model implements \Laravel\Passport\Contracts\ScopeAuthorizable
{
    public const SCOPE_READ = 'read';

    public const SCOPE_ADMIN = 'admin';

    protected $fillable = ['name', 'scope'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** Passport-style scope check, so the owner can carry this token like an OAuth one: admin tokens may do anything, read tokens only read. */
    public function can(string $scope): bool
    {
        return $this->scope === self::SCOPE_ADMIN || in_array($scope, [self::SCOPE_READ, 'mcp:use'], true);
    }

    public function cant(string $scope): bool
    {
        return ! $this->can($scope);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Create a token for $user. Returns the model and the plaintext token, which is
     * never stored and cannot be shown again.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name, string $scope): array
    {
        $plain = 'lm_'.Str::random(40);

        $token = new self(['name' => $name, 'scope' => $scope]);
        $token->user_id = $user->id;
        $token->token_hash = self::hash($plain);
        $token->token_prefix = substr($plain, 0, 8);
        $token->save();

        return [$token, $plain];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findByPlain(string $plain): ?self
    {
        return self::query()->where('token_hash', self::hash($plain))->first();
    }

    /** The guard callback for the MCP endpoint: the owner of a usable bearer token, carrying that token. */
    public static function userFor(\Illuminate\Http\Request $request): ?User
    {
        $plain = $request->bearerToken();
        $token = $plain ? self::findByPlain($plain) : null;

        if ($token === null || ! $token->isUsable()) {
            return null;
        }

        // Keep last_used_at roughly current without a write on every call.
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $token->user->withAccessToken($token);
    }

    /** A token is only as strong as its owner: disabled or demoted creators kill their admin tokens. */
    public function isUsable(): bool
    {
        $owner = $this->user;

        if ($owner === null || ! $owner->isActive()) {
            return false;
        }

        return $this->scope !== self::SCOPE_ADMIN || $owner->isAdmin();
    }
}
