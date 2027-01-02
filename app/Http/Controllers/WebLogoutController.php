<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Zekini\GoogleSignIn\Sso\FleetSso;
use Zekini\GoogleSignIn\Sso\SsoController;

final class WebLogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if (FleetSso::signedIn($request)) {
            return app(SsoController::class)->logout($request);
        }

        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');
        $guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/app');
    }
}
