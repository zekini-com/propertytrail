<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\EnvironmentStamp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HtmlResponse;
use Symfony\Component\HttpFoundation\Response;
use Zekini\AppChrome\EnvironmentLabel;

/**
 * Outside production every page opens with the label bar and every answer names its environment (standards
 * docs/environment-label.md). Global, so the app shell, the public pages, the API docs and the error pages all get
 * it from one place. Production is left exactly as it was.
 */
final class ShowEnvironmentLabel
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (!EnvironmentLabel::active()) {
            return $next($request);
        }

        // The v2 envelope names the environment in its meta: the label, so a DR box does not say production.
        config(['api-contract.environment' => EnvironmentLabel::environment()]);

        $response = $next($request);

        foreach (EnvironmentStamp::headers() as $name => $value) {
            $response->headers->set($name, $value);
        }

        $type = (string) $response->headers->get('Content-Type', 'text/html');

        if ($response instanceof HtmlResponse && str_starts_with(strtolower($type), 'text/html')) {
            // setContent replaces `original`, which tests and the exception pages read.
            /** @var mixed $original */
            $original = $response->original;
            $response->setContent($this->label((string) $response->getContent()));
            $response->original = $original;
        }

        return $response;
    }

    /** The bar first inside `<body>`, and the short tag in front of the title so a pinned tab is marked too. */
    private function label(string $html): string
    {
        $bar = view('chrome.env-label')->render();
        $labelled =
            preg_replace_callback('/<body\b[^>]*>/i', static fn(array $body): string => $body[0] . $bar, $html, 1)
            ?? $html;

        return (
            preg_replace_callback(
                '/<title\b[^>]*>/i',
                static fn(array $title): string => $title[0] . EnvironmentLabel::tag() . ' ',
                $labelled,
                1,
            ) ?? $labelled
        );
    }
}
