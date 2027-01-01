<?php

declare(strict_types=1);

use App\Exceptions\PlanLimitExceeded;
use App\Http\Middleware\EnsurePropertyAccess;
use App\Http\Middleware\ForbidProxyTransform;
use App\Http\Middleware\NoIndexHeader;
use App\Http\Middleware\RequireResolvedOrganisationForWrites;
use App\Http\Middleware\ResolveCurrentOrganisation;
use App\Http\Middleware\ShowEnvironmentLabel;
use App\Support\Auth\QuietSsoPolicyOutage;
use App\Support\DatabaseWall\OpenWallForUnheldRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Zekini\StepCounts\Http\CountSteps;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: static function (): void {
            Route::prefix('api/v1')->group(__DIR__ . '/../routes/webhooks.php');

            // The api-contract envelope (standards docs/api-contract.md section 4): the same routes under v2, wrapped.
            // payload:off because request bodies carry tenant names, numbers, notes and signatures.
            Route::prefix('api/v2')
                ->middleware(['api', 'api-contract:payload:off,version:v2'])
                ->name('v2.')
                ->group(__DIR__ . '/../routes/api.php');
        },
    )
    // Channel sign-in for the app's own signed-in users, on the same session the API uses.
    ->withBroadcasting(__DIR__ . '/../routes/channels.php', [
        'prefix' => 'api',
        'middleware' => ['api', 'auth:sanctum', 'zekini.auth.two-factor-session'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Outermost, so the maintenance page and every other error page are labelled too.
        $middleware->prepend(ShowEnvironmentLabel::class);

        $middleware->api(prepend: [
            // First, so a refused call is recorded too.
            'audit-api-call',
            OpenWallForUnheldRoutes::class,
            EnsureFrontendRequestsAreStateful::class,
            StartSession::class,
            ResolveCurrentOrganisation::class,
            RequireResolvedOrganisationForWrites::class,
        ]);

        // The capture routes authenticate with a token header and use no cookie, so there is nothing to forge.
        $middleware->preventRequestForgery(except: ['api/v1/capture/*', 'api/v2/capture/*']);

        $middleware->alias([
            'property.access' => EnsurePropertyAccess::class,
        ]);

        $middleware->web(append: [
            ResolveCurrentOrganisation::class,
            ForbidProxyTransform::class,
            NoIndexHeader::class,
        ], prepend: [
            OpenWallForUnheldRoutes::class,
        ]);

        // Where people stop while they sign in and get started, as totals (App\Support\PropertyTrailSteps). Right
        // after the session starts, so a refusal is counted too.
        $middleware->appendToGroup('web', CountSteps::class);
        $middleware->appendToGroup('api', CountSteps::class);
        $middleware->appendToPriorityList(StartSession::class, CountSteps::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn(Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->report(new QuietSsoPolicyOutage());

        $exceptions->render(function (PlanLimitExceeded $exception, Request $request): ?JsonResponse {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'plan_limit',
                'message' => $exception->getMessage(),
                'upgrade' => $exception->upgrade(),
            ], HttpResponse::HTTP_PAYMENT_REQUIRED);
        });
    })
    ->create();
