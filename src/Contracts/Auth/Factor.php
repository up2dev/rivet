<?php

namespace Rivet\Contracts\Auth;

use Rivet\Data\Models\Auth\TwoFactorMethod;

/**
 * A two-factor method, declared in config('two_factor.factors').
 */
interface Factor
{
    /**
     * Start the enrollment.
     *
     * @return array<string, mixed> The response body
     */
    public function setup(TwoFactorMethod $method): array;

    /**
     * Prepare a verification, such as sending a code.
     *
     * @return array<string, mixed> The response body
     */
    public function challenge(TwoFactorMethod $method): array;

    /**
     * @param  array<string, mixed>  $input  The request body
     */
    public function verify(TwoFactorMethod $method, array $input): bool;
}
