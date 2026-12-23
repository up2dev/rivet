<?php

namespace Rivet\Data\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * A single-use token, sent in the password emails. Only its SHA-256 hash is stored.
 */
class Token extends BaseModel
{
    use MassPrunable;

    /**
     * Account created without password.
     */
    public const PURPOSE_PWD_CREATE = 'pwd_create';

    public const PURPOSE_PWD_FORGOT = 'pwd_forgot';

    public const PASSWORD_PURPOSES = [
        self::PURPOSE_PWD_CREATE, self::PURPOSE_PWD_FORGOT,
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime', 'expires_at' => 'datetime',
        ];
    }

    protected $fillable = ['name', 'token', 'purpose', 'expires_at'];

    protected $hidden = ['token'];

    public function tokenable(): MorphTo
    {
        return $this->morphTo('tokenable');
    }

    /**
     * @param  string|string[]  $purposes
     */
    #[Scope]
    protected function forPurpose(Builder $query, string|array $purposes): Builder
    {
        return $query->whereIn('purpose', (array) $purposes);
    }

    /**
     * Not expired. A token without expiry date never expires.
     */
    #[Scope]
    protected function valid(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }

    protected function token(): Attribute
    {
        return Attribute::set(fn (string $value) => self::hashToken($value));
    }

    public function isExpired(): bool
    {
        return ! is_null($this->expires_at) && $this->expires_at->isPast();
    }

    /**
     * Find a valid token from its plain value.
     *
     * @param  string|string[]  $purposes
     */
    public static function findValid(string $plain, string|array $purposes): ?static
    {
        return static::where('token', self::hashToken($plain))
            ->forPurpose($purposes)->valid()->first();
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * Prefix, entropy and CRC32 checksum.
     */
    public static function generateTokenString(): string
    {
        $entropy = Str::random(40);

        return config('auth.token_prefix').$entropy.hash('crc32b', $entropy);
    }

    /**
     * Expired tokens, removed by `php artisan model:prune`.
     */
    public function prunable(): Builder
    {
        return static::whereNotNull('expires_at')->where('expires_at', '<=', now());
    }
}
