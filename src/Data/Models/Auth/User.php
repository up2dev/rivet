<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Rivet\Data\Models\BaseAuthModel;
use Rivet\Data\Models\Token;
use Rivet\Database\Factories\Auth\UserFactory;

class User extends BaseAuthModel
{
    use HasFactory, SoftDeletes, UserTrait;

    public $log_uid = 'User';

    protected $attributes = ['is_active' => true];

    protected $fillable = ['login', 'email', 'email_verified_at', 'password'];

    protected $hidden = [
        'password', 'remember_token', 'pivot', 'deleted_at', 'email_token',
    ];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'is_active' => 'boolean', 'password' => 'hashed'];
    }

    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }

    /**
     * Find a user of the application's own model, ignoring the case unless
     * 'auth.login_case_sensitive' is set.
     */
    public static function findByLogin(string $login): ?self
    {
        $query = config('crud.user_model')::query();

        return config('auth.login_case_sensitive')
            ? $query->firstWhere('login', $login)
            : $query->whereRaw('LOWER(login) = ?', [Str::lower($login)])->first();
    }

    public static function emailTokenize(): string
    {
        do {
            $token = Str::random(32);
        } while (self::where('email_token', $token)->exists());

        return $token;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role')->without(['users', 'permissions']);
    }

    public function pwdTokens(): MorphMany
    {
        return $this->morphMany(Token::class, 'tokenable');
    }

    public function twoFactorMethods(): HasMany
    {
        return $this->hasMany(TwoFactorMethod::class);
    }

    public function confirmedTwoFactorMethods(): HasMany
    {
        return $this->twoFactorMethods()->whereNotNull('confirmed_at');
    }

    public function twoFactorRecoveryCodes(): HasMany
    {
        return $this->hasMany(TwoFactorRecoveryCode::class);
    }

    /**
     * Whether a two-factor method, or this one, is confirmed.
     */
    public function hasTwoFactorMethod(?string $method = null): bool
    {
        return $this->confirmedTwoFactorMethods()
            ->when($method, fn ($query) => $query->where('method', $method))
            ->exists();
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => Str::lower($value));
    }
}
