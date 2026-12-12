<?php

declare(strict_types=1);

namespace App\Support\Discoverability;

use App\Http\Controllers\Marketing\AboutController;
use App\Http\Controllers\Marketing\FaqController;
use App\Http\Controllers\Marketing\HelpController;
use App\Http\Controllers\Marketing\PrivacyController;
use App\Http\Controllers\Marketing\RefundController;
use App\Http\Controllers\Marketing\ResourcesController;
use App\Http\Controllers\Marketing\SampleReportController;
use App\Http\Controllers\TermsController;
use App\Support\Legal;

/**
 * Every public page a crawler should find: the one list behind sitemap.xml and both llms files
 * (standards docs/discoverability.md §1). A new public page is added here.
 */
final class PageCatalogue
{
    /**
     * `body` is Markdown where the page has a Markdown source, for llms-full.txt.
     *
     * @return list<array{path: string, title: string, description: string, body: string|null}>
     */
    public static function pages(): array
    {
        $pages = [
            self::page('/', (string) config('discoverability.name'), (string) config('discoverability.description')),
            self::page('/about', AboutController::TITLE, AboutController::DESCRIPTION, self::file(Legal::ABOUT_FILE)),
            self::page('/sample-report', SampleReportController::TITLE, SampleReportController::DESCRIPTION),
            self::page('/faq', FaqController::TITLE, FaqController::DESCRIPTION),
            self::page('/resources', ResourcesController::TITLE, ResourcesController::DESCRIPTION),
        ];

        foreach (ResourcesController::ARTICLES as $slug => $article) {
            $body = implode("\n\n", array_map(
                static fn(array $section): string => "### {$section['heading']}\n\n{$section['body']}",
                $article['sections'],
            ));
            $pages[] = self::page('/resources/' . $slug, $article['title'], $article['description'], $body);
        }

        $pages[] = self::page('/help', HelpController::TITLE, HelpController::DESCRIPTION);

        foreach (HelpController::ARTICLES as $slug => $article) {
            $body = implode("\n", array_map(static fn(string $step): string => "- {$step}", $article['steps']));
            $pages[] = self::page('/help/' . $slug, $article['title'], $article['description'], $body);
        }

        return [
            ...$pages,
            self::page('/terms', TermsController::TITLE, TermsController::DESCRIPTION, self::file(Legal::TERMS_FILE)),
            self::page(
                '/privacy',
                PrivacyController::TITLE,
                PrivacyController::DESCRIPTION,
                PrivacyController::markdown(),
            ),
            self::page(
                '/refund-and-cancellation',
                RefundController::TITLE,
                RefundController::DESCRIPTION,
                self::file(Legal::REFUNDS_FILE),
            ),
        ];
    }

    /** The canonical address of a path, on the configured host whatever the request used. */
    public static function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/') . '/' . ltrim($path, '/');
    }

    public static function indexable(): bool
    {
        return config('discoverability.indexing') === 'index';
    }

    /** @return array{path: string, title: string, description: string, body: string|null} */
    private static function page(string $path, string $title, string $description, ?string $body = null): array
    {
        return ['path' => $path, 'title' => $title, 'description' => $description, 'body' => $body];
    }

    private static function file(string $file): string
    {
        return trim((string) file_get_contents(base_path($file)));
    }
}
