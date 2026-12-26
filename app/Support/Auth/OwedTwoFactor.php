<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Zekini\Auth\Http\Middleware\EnforceTwoFactorOnApiSession;

/**
 * Somebody with two-factor on who comes back on their "remember me" cookie still owes a code, and the API refuses
 * them until they give it. The app page puts such a session back on the code step, signed out, instead of opening
 * an app in which every call fails.
 */
final readonly class OwedTwoFactor
{
    public function __construct(
        private EnforceTwoFactorOnApiSession $check,
    ) {}

    /** True when the session was put back on the code step. */
    public function returnToCodeStep(Request $request): bool
    {
        $guard = Auth::guard('web');

        // The API's own check, so the page and the API can never disagree about who owes a code.
        if (
            !$guard instanceof SessionGuard
            || !$guard->check()
            || $this->check->handle($request, static fn(): Response => response()->noContent())->isSuccessful()
        ) {
            return false;
        }

        Session::put(['login.id' => $guard->id(), 'login.remember' => $guard->viaRemember()]);
        Session::now('two_factor_pending', true);
        // This browser only: a full sign-out would end "remember me" on the person's other devices too.
        $guard->logoutCurrentDevice();

        return true;
    }
}
