<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Discoverability\PageCatalogue;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Says noindex on every web response while config/discoverability.php declares it (discoverability.md §6). */
final class NoIndexHeader
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!PageCatalogue::indexable()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
