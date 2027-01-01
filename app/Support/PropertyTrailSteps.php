<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Zekini\StepCounts\Outcome;
use Zekini\StepCounts\StepMap;

/**
 * What zekini/step-counts counts here (standards docs/step-counts.md): who gets through signing in and getting started.
 * Totals only. Nobody pays here. The privacy notice's "Steps we count" lists these steps, so a new kind of step needs a
 * new notice first.
 */
final class PropertyTrailSteps extends StepMap
{
    /** @return array<string, string> */
    #[Override]
    public function steps(): array
    {
        return [
            'sign_in_page' => 'Opened the sign-in page',
            'sso_start' => 'Went to Fleet SSO',
            'sso_back' => 'Came back from Fleet SSO',
            'terms' => 'Accepted the terms',
            'organisation' => 'Created an organisation',
            'invitation' => 'Accepted an invitation',
        ];
    }

    #[Override]
    public function step(Request $request): ?string
    {
        if ($request->isMethod('GET')) {
            return match ($request->path()) {
                'login' => $request->user() === null ? 'sign_in_page' : null,
                // The silent check is made by the page, not by a person.
                'auth/sso' => $request->boolean('silent') ? null : 'sso_start',
                'auth/sso/callback' => 'sso_back',
                default => null,
            };
        }

        // Somebody who is not signed in has to do that first. A call with an API token is a machine's: it keeps no
        // session, so each one would count again.
        if (!$request->isMethod('POST') || $request->user() === null || $request->bearerToken() !== null) {
            return null;
        }

        return match (true) {
            $request->is('api/*/auth/terms') => 'terms',
            $request->is('api/*/organisations') => 'organisation',
            $request->is('api/*/invitations/*/accept') => 'invitation',
            default => null,
        };
    }

    #[Override]
    public function isOurs(Request $request): bool
    {
        return str_ends_with(strtolower((string) data_get($request->user(), 'email')), '@zekini.co.za');
    }

    /** What the status code does not show. Null: the package's own rule. */
    #[Override]
    public function outcome(Request $request, Response $response): ?Outcome
    {
        return match (true) {
            // The sign-in page went to ask Fleet SSO silently, and was not shown.
            $request->is('login') && $response->isRedirection() => Outcome::NotYet,
            // A refused sign-in is a redirect that carries its reason.
            $response->isRedirection() && in_array('error', Arr::wrap($request->session()->get('_flash.new')), true)
                => Outcome::Refused,
            default => null,
        };
    }
}
