<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Rivet\Data\Models\BaseModel;

/**
 * A two-factor method ('totp' or 'email') of a user, unusable until it is
 * confirmed with a first code.
 */
class TwoFactorMethod extends BaseModel
{
    protected $table = 'user_two_factor_methods';

    protected $fillable = ['user_id', 'method', 'secret', 'confirmed_at'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted', 'confirmed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
