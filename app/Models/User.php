<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use \Laravel\Passport\HasApiTokens;
    use \Sunlit\Foundation\Support\Concerns\HasTimezone;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_USER = 'user';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    public const STATUS_DISABLED = 'disabled';

    /** role and status are deliberately NOT mass assignable. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    /** So an account made by the package's sign-up is complete before it is read back. */
    protected $attributes = ['role' => self::ROLE_USER, 'status' => self::STATUS_ACTIVE];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** The package's word for "may use the site": LabMan keeps it in status, not an approved_at column. */
    public function isApproved(): bool
    {
        return $this->isActive();
    }

    /** Let a waiting account in. A disabled one stays disabled. */
    public function approve(): static
    {
        if ($this->status === self::STATUS_PENDING) {
            $this->forceFill(['status' => self::STATUS_ACTIVE])->save();
        }

        return $this;
    }

    /** Active admins, used to protect the last one. */
    public static function activeAdmins()
    {
        return static::query()->where('role', self::ROLE_ADMIN)->where('status', self::STATUS_ACTIVE);
    }
}
