<?php

declare(strict_types=1);

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The API reference, generated from the routes (standards docs/api-documentation.md) as two separate
 * definitions, never one document with an internal section left in.
 *
 * - public: what a caller outside the app may use, at /docs/api, readable without signing in.
 * - internal: every other route under /api, the app's own screens included. Served at /docs/internal behind
 *   Scramble's RestrictedDocsAccess, which refuses everyone outside a local environment.
 */
final class ApiDocumentationServiceProvider extends ServiceProvider
{
    /**
     * The addresses of the public definition. An allowlist, so a new endpoint is internal until someone
     * decides, and checks, that it is public. The enveloped v2 form is the one documented for outside callers.
     *
     * @var list<string>
     */
    public const array PUBLIC_URIS = [
        'api/v2/health',
        'api/v2/pilot-enquiries',
    ];

    public function boot(): void
    {
        $isPublic = static fn(Route $route): bool => in_array($route->uri(), self::PUBLIC_URIS, strict: true);

        $internal = Scramble::configure();
        $internal->routes(
            static fn(Route $route): bool => str_starts_with($route->uri(), 'api/') && !$isPublic($route),
        );
        $internal->expose(ui: '/docs/internal', document: '/docs/internal.json');

        $public = Scramble::registerApi('public', [
            'info' => [
                'version' => (string) config('app.version'),
                'description' => 'What a caller outside PropertyTrail may use without signing in: the service health check and the pilot enquiry form.',
            ],
            'ui' => ['title' => 'PropertyTrail API'],
            'middleware' => ['web'],
        ]);
        $public->routes($isPublic);
        $public->expose(ui: '/docs/api', document: '/docs/api.json');
    }
}
