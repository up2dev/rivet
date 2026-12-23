<?php

namespace Rivet\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Http\Controllers\BaseController;

class UserController extends BaseController
{
    /**
     * Fields a user cannot change on their own account: roles are granted by
     * an administrator, the others have their own dedicated flow.
     */
    private const PROTECTED_PROFILE_FIELDS = [
        'roles', 'is_active', 'password', 'email_token', 'email_verified_at',
    ];

    /**
     * PUT /auth - edit the current user's own profile.
     */
    public function editProfile(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->update(
            $request->except(self::PROTECTED_PROFILE_FIELDS), $request->user()->id
        ));
    }

    /**
     * GET /auth/user/email/{token} - confirm an email address.
     */
    public function validate(string $token, Request $request): JsonResponse
    {
        $user = config('crud.user_model')::firstWhere('email_token', $token);

        if (is_null($user)) {
            return $this->respond(trans('rivet::user.unverified'), 500);
        }

        $user->email_verified_at = now();
        $user->save();

        return $this->respond(trans('rivet::user.login'));
    }
}
