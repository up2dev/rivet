<?php

namespace Rivet\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Rivet\Data\Models\Auth\User;
use Rivet\Data\Repositories\Auth\UserRepository;

/**
 * Issues every Sanctum token: login, two-factor and refresh.
 */
class AccessTokenService
{
    public function __construct(private readonly UserRepository $users) {}

    /**
     * Issue a token and return the login response body.
     *
     * @param  bool  $prune  Also remove the expired tokens and this device's previous one
     * @return array{token: string, token_type: string, expires_at: string|null, user: User}
     */
    public function issue(User $user, Request $request, bool $prune = true): array
    {
        if ($prune) {
            $this->prune($user, $request);
        }

        $token = $user->createToken(
            Hash::make((string) $request->userAgent()), ['*'], $this->expiresAt()
        );

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'bearer',
            'expires_at' => $token->accessToken->expires_at?->format('Y-m-d\TH:i:s.u\Z'),
            'user' => $this->users->loadRelations($user),
        ];
    }

    public function prune(User $user, Request $request): void
    {
        foreach ($user->tokens as $token) {
            if ($token->expires_at?->isPast() || Hash::check((string) $request->userAgent(), $token->name)) {
                $token->delete();
            }
        }

        $user->unsetRelation('tokens');
    }

    public function expiresAt(): ?Carbon
    {
        $minutes = config('sanctum.expiration_override') ?? config('sanctum.expiration');

        return is_null($minutes) ? null : now()->addMinutes((int) $minutes);
    }
}
