<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Discoverability\PageCatalogue;
use App\Support\Legal;
use Illuminate\Http\Response;

/** sitemap.xml, robots.txt and the llms files, all from config/discoverability.php and the page catalogue. */
final class DiscoverabilityController extends Controller
{
    public function sitemap(): Response
    {
        abort_unless(PageCatalogue::indexable(), Response::HTTP_NOT_FOUND);

        $urls = implode('', array_map(
            static fn(array $page): string => '<url><loc>' . e(PageCatalogue::url($page['path'])) . '</loc></url>',
            PageCatalogue::pages(),
        ));

        return response(
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . $urls
            . '</urlset>',
            Response::HTTP_OK,
            ['Content-Type' => 'application/xml; charset=utf-8'],
        );
    }

    public function robots(): Response
    {
        $state = PageCatalogue::indexable()
            ? '# This site is open to search engines and AI crawlers.'
            : '# This site is not to be indexed yet: every response says so in X-Robots-Tag.';

        return $this->text(
            "{$state}\nUser-agent: *\nDisallow:\n\nSitemap: " . PageCatalogue::url('/sitemap.xml') . "\n",
        );
    }

    public function llms(): Response
    {
        return $this->llmsFile(full: false);
    }

    public function llmsFull(): Response
    {
        return $this->llmsFile(full: true);
    }

    private function llmsFile(bool $full): Response
    {
        abort_unless(PageCatalogue::indexable(), Response::HTTP_NOT_FOUND);

        $name = (string) config('discoverability.name');
        $text =
            "# {$name}\n\n> "
            . (string) config('discoverability.description')
            . "\n\n{$name} is "
            . (string) config('discoverability.category')
            . '. Made by '
            . Legal::VENDOR_NAME
            . " in South Africa.\n\n## Pages\n";

        foreach (PageCatalogue::pages() as $page) {
            $link = "[{$page['title']}](" . PageCatalogue::url($page['path']) . ')';

            if (!$full) {
                $text .= "- {$link}: {$page['description']}\n";

                continue;
            }

            $text .= "\n## {$link}\n\n" . ($page['body'] ?? $page['description']) . "\n";
        }

        return $this->text($text);
    }

    private function text(string $body): Response
    {
        return response($body, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
