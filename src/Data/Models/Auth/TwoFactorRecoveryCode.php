<?php
/**
 * TwoFactorRecoveryCode class file
 *
 * PHP Version 8.1
 *
 * @category Model
 * @package  Rivet\Data\Models\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
namespace Rivet\Data\Models\Auth;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Rivet\Data\Models\BaseModel;

/**
 * One unused two-factor recovery code. Only its SHA-256 hash is stored.
 *
 * @category Model
 * @package  Rivet\Data\Models\Auth
 * @license  https://opensource.org/licenses/MIT MIT License
 */
class TwoFactorRecoveryCode extends BaseModel
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'user_two_factor_recovery_codes';

    /**
     * Not logged: the hash has no value in the logs.
     *
     * @var string|null
     */
    public $log_uid = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [ 'user_id', 'code_hash' ];

    /**
     * The attributes hidden from serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [ 'code_hash' ];

    /**
     * Get the code's owner.
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
