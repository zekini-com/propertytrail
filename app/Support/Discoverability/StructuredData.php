<?php

declare(strict_types=1);

namespace App\Support\Discoverability;

use App\Support\Legal;

/** The JSON-LD on every indexable public page (standards docs/discoverability.md §2). */
final class StructuredData
{
    public static function json(): string
    {
        $name = (string) config('discoverability.name');
        $home = PageCatalogue::url('/');
        $organisation = PageCatalogue::url('/about') . '#organization';

        $offers = [];

        /** @var array<string, array{name: string, price_monthly_cents: int}> $plans */
        $plans = config('plans.plans');

        foreach ($plans as $plan) {
            $offers[] = [
                '@type' => 'Offer',
                'name' => $plan['name'],
                'price' => number_format($plan['price_monthly_cents'] / 100, 2, '.', ''),
                'priceCurrency' => config('plans.currency'),
            ];
        }

        /** @var list<string> $sameAs */
        $sameAs = config('discoverability.same_as');

        return json_encode(
            [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'SoftwareApplication',
                        'name' => $name,
                        'description' => config('discoverability.description'),
                        'applicationCategory' => 'BusinessApplication',
                        'keywords' => config('discoverability.category'),
                        'operatingSystem' => 'Web',
                        'url' => $home,
                        'offers' => $offers,
                        'publisher' => ['@id' => $organisation],
                    ],
                    [
                        '@type' => 'Organization',
                        '@id' => $organisation,
                        'name' => $name,
                        'legalName' => Legal::VENDOR_NAME,
                        'url' => $home,
                        'logo' => PageCatalogue::url('/icons/icon-512.png'),
                        ...($sameAs === [] ? [] : ['sameAs' => $sameAs]),
                    ],
                    ['@type' => 'WebSite', 'name' => $name, 'url' => $home],
                ],
            ],
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES,
        );
    }
}
