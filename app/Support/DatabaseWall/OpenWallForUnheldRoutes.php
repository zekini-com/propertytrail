<?php

declare(strict_types=1);

namespace App\Support\DatabaseWall;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Zekini\DatabaseWall\DatabaseWall;

/**
 * Opens the database wall on a route that asks for no sign-in (standards docs/database-wall.md section 3): a capture,
 * signing, report or share link names its record by token, even when the person holding it happens to be signed in to
 * another organisation. A signed-in route that rightly crosses says so itself with `across.organisations`.
 */
final class OpenWallForUnheldRoutes
{
    public function __construct(
        private readonly DatabaseWall $wall,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->asksForSignIn($request)) {
            $this->wall->openForRequest();
        }

        /** @var Response */
        return $next($request);
    }

    private function asksForSignIn(Request $request): bool
    {
        $named = array_filter($request->route()?->gatherMiddleware() ?? [], is_string(...));

        return preg_grep('/(^auth(:|$)|\bAuthenticate\b)/', $named) !== [];
    }
}
