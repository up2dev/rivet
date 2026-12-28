<?php

namespace Rivet\Services\TwoFactor;

use Rivet\Contracts\Auth\Factor;
use Rivet\Data\Models\Auth\TwoFactorMethod;
use Rivet\Services\TwoFactorService;

class TotpFactor implements Factor
{
    public function __construct(private readonly TwoFactorService $service) {}

    public function setup(TwoFactorMethod $method): array
    {
        $secret = $this->service->generateSecret();
        $method->update(['secret' => $secret]);

        return [
            'secret' => $secret,
            'qr_uri' => $this->service->qrCodeUri($method->user, $secret),
        ];
    }

    public function challenge(TwoFactorMethod $method): array
    {
        return [];
    }

    public function verify(TwoFactorMethod $method, array $input): bool
    {
        return $this->service->verifyTotp(
            (string) $method->secret, (string) ($input['code'] ?? ''), $method->user
        );
    }
}
