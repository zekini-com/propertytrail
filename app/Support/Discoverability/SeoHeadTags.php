<?php

declare(strict_types=1);

namespace App\Support\Discoverability;

/**
 * The search and sharing tags in every page's head, in one place (standards docs/seo-discoverability.md).
 * A public page gets its description, canonical address and sharing card; the app's own screens, which
 * include private signing links, are always kept out of search results.
 */
final class SeoHeadTags
{
    /** The tags for a server-rendered public page. */
    public static function marketing(string $title, string $description, string $path): string
    {
        $tags = [
            '<meta name="description" content="' . e($description) . '">',
            ...(PageCatalogue::indexable() ? self::sharing($title, $description, $path) : [self::NOINDEX]),
        ];

        foreach (['google' => 'google-site-verification', 'bing' => 'msvalidate.01'] as $engine => $name) {
            $token = (string) config('discoverability.verification.' . $engine);

            if ($token !== '') {
                $tags[] = '<meta name="' . $name . '" content="' . e($token) . '">';
            }
        }

        return implode("\n", $tags);
    }

    /**
     * The canonical address, the card a shared link shows, and the structured data.
     *
     * @return list<string>
     */
    private static function sharing(string $title, string $description, string $path): array
    {
        $url = e(PageCatalogue::url($path));

        return [
            '<link rel="canonical" href="' . $url . '">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="' . e((string) config('discoverability.name')) . '">',
            '<meta property="og:title" content="' . e($title) . '">',
            '<meta property="og:description" content="' . e($description) . '">',
            '<meta property="og:url" content="' . $url . '">',
            '<meta property="og:image" content="' . e(PageCatalogue::url('/icons/icon-512.png')) . '">',
            '<meta name="twitter:card" content="summary">',
            '<meta name="twitter:title" content="' . e($title) . '">',
            '<meta name="twitter:description" content="' . e($description) . '">',
            '<script type="application/ld+json">' . StructuredData::json() . '</script>',
        ];
    }

    /** The app shell with the tag that keeps its screens out of search results, whatever the host. */
    public static function spaShell(string $html): string
    {
        return str_replace('</head>', self::NOINDEX . '</head>', $html);
    }

    private const string NOINDEX = '<meta name="robots" content="noindex, nofollow">';
}
