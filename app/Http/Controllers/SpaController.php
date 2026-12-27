<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Auth\OwedTwoFactor;
use App\Support\Discoverability\SeoHeadTags;
use App\Support\ErrorReporterTag;
use App\Support\PulseBrowser;
use App\Support\RealtimeConfig;
use App\Support\SiteFooter;
use App\Support\SpaBuild;
use App\Support\Tenancy\CurrentOrganisation;
use App\Support\ThemeBoot;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;
use Zekini\Auth\Support\AuthBootstrap;
use Zekini\GoogleSignIn\Sso\FleetSso;

final class SpaController extends Controller
{
    public function __construct(
        private readonly CurrentOrganisation $currentOrganisation,
        private readonly OwedTwoFactor $owedTwoFactor,
    ) {}

    public function __invoke(Request $request): Response
    {
        $shellPath = resource_path('spa/index.html');

        try {
            $html = file_get_contents($shellPath);
        } catch (Throwable) {
            $html = false;
        }

        if ($html === false) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'SPA shell is missing.');
        }

        if ($this->owedTwoFactor->returnToCodeStep($request)) {
            $this->currentOrganisation->clear();
        }

        $bootstrap = [
            'appName' => config('app.name'),
            'version' => config('app.version'),
            'build' => SpaBuild::id(),
            'siteFooter' => SiteFooter::line(),
            'currentOrganisationId' => $this->currentOrganisation->id(),
            'realtime' => RealtimeConfig::forBrowser(),
            'googleEnabled' =>
                is_string(config('services.google.client_id'))
                    && config('services.google.client_id') !== ''
                    && is_string(config('services.google.client_secret'))
                    && config('services.google.client_secret') !== '',
            'ssoEnabled' => FleetSso::enabled(),
            // /login is the shared zekini SSO page, so the app has no sign-in page of its own to show.
            'ssoLoginPage' => FleetSso::enabled() && config('fleet-sso.login_page') === true,
            'ssoSession' => FleetSso::signedIn($request),
            ...AuthBootstrap::for($request),
            // After the spread: the package sends its own, unset, termsUrl.
            'termsUrl' => url('/terms'),
        ];

        $script =
            '<script>window.__PROPERTYTRAIL_BOOTSTRAP__=' . json_encode($bootstrap, JSON_THROW_ON_ERROR) . ';</script>';
        $html = str_replace('</head>', ThemeBoot::tag() . $script . PulseBrowser::tags() . '</head>', $html);
        $html = ErrorReporterTag::inject(SeoHeadTags::spaShell($html));

        return response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => PulseBrowser::contentSecurityPolicy(
                "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'",
            ),
        ]);
    }
}
