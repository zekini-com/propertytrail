<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Factories\UserWriteFactory;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Zekini\Auth\Enums\TermsAcceptanceSource;
use Zekini\Auth\Services\FreshSignIn;
use Zekini\GoogleSignIn\Contracts\SignedInResponder;
use Zekini\GoogleSignIn\Sso\FleetSso;

/**
 * What happens once Google or Fleet SSO has identified a user. Google does not stand in for two-factor
 * authentication: such an account goes to the code step, signed out. Fleet SSO does (standards
 * docs/authentication.md section 10). Everyone else is signed in and lands on the app.
 */
final readonly class GoogleSignedInResponder implements SignedInResponder
{
    public function __construct(
        private UserWriteFactory $users,
        private FreshSignIn $freshSignIn,
    ) {}

    #[\Override]
    public function signedIn(Request $request, Authenticatable $user): Response
    {
        // Before the user is authenticated, the order that is safe against session fixation.
        $request->session()->regenerate();

        if (
            $user instanceof User
            && $user->getAttribute('two_factor_confirmed_at') !== null
            && !FleetSso::signedIn($request)
        ) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect('/app?auth_error=google_two_factor');
        }

        Auth::login($user);
        $request->session()->put('two_factor_verified', true);

        // Fleet SSO can sign somebody in with no prompt, and its page does not mention our terms, so only Google
        // counts as the person being there and as accepting the terms stated under its button.
        if (!FleetSso::signedIn($request)) {
            $this->freshSignIn->record($request, $user);

            if ($user instanceof User && !$this->users->hasAcceptedTerms($user)) {
                $this->users->acceptTerms($user, TermsAcceptanceSource::Social);
            }
        }

        return redirect('/app');
    }
}
