<?php

namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Rivet\Data\Models\BaseModel;

/**
 * An unused two-factor recovery code. Only its SHA-256 hash is stored.
 */
class TwoFactorRecoveryCode extends BaseModel
{
    protected $table = 'user_two_factor_recovery_codes';

    protected $fillable = ['user_id', 'code_hash'];

    protected $hidden = ['code_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
