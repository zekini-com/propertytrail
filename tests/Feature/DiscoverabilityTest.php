<?php

declare(strict_types=1);

use App\Support\Discoverability\PageCatalogue;
use App\Support\Ga4Tag;

use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

/** @return list<string> */
function sitemapPaths(): array
{
    $xml = simplexml_load_string((string) get('/sitemap.xml')->assertOk()->getContent());
    $paths = [];

    foreach ($xml->url as $url) {
        $paths[] = parse_url((string) $url->loc, PHP_URL_PATH) ?: '/';
    }

    return $paths;
}

/** @return list<array<string, mixed>> */
function jsonLdGraph(string $html): array
{
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);

    return json_decode($match[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR)['@graph'];
}

it('lists every public page in an XML sitemap, about included', function (): void {
    get('/sitemap.xml')->assertHeader('Content-Type', 'application/xml; charset=utf-8');

    expect(sitemapPaths())->toContain('/', '/about', '/faq', '/terms', '/help/set-up-a-property');
});

it('serves each sitemap page with one h1 and its own title, description and social tags', function (): void {
    $titles = [];

    foreach (sitemapPaths() as $path) {
        $html = (string) get($path)->assertOk()->getContent();
        preg_match('#<title>(.*?)</title>#', $html, $title);
        $titles[] = $title[1];

        expect(preg_match_all('/<h1[ >]/', $html))
            ->toBe(1, $path)
            ->and($html)
            ->toContain('<link rel="canonical" href="' . PageCatalogue::url($path) . '">')
            ->toContain('name="description"')
            ->toContain('property="og:title"')
            ->toContain('name="twitter:card"');
    }

    expect($titles)->toBe(array_values(array_unique($titles)));
});

it('describes the product, the maker and the site in JSON-LD from the catalogue', function (): void {
    $html = (string) get('/')->getContent();
    $graph = jsonLdGraph($html);

    expect(array_column($graph, '@type'))
        ->toBe(['SoftwareApplication', 'Organization', 'WebSite'])
        ->and($graph[0]['description'])
        ->toBe(config('discoverability.description'))
        ->and($html)
        ->toContain('<meta name="description" content="' . e(config('discoverability.description')) . '">')
        ->and(array_column($graph[0]['offers'], 'price'))
        ->toBe(array_values(array_map(fn(array $plan): string => number_format(
            $plan['price_monthly_cents'] / 100,
            2,
            '.',
            '',
        ), config('plans.plans'))))
        ->and($graph[1]['@id'])
        ->toBe(PageCatalogue::url('/about') . '#organization');
});

it('serves both llms files as text with every sitemap page', function (string $file): void {
    $response = get($file)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');

    expect($response->getContent())->toContain((string) config('discoverability.description'));

    foreach (sitemapPaths() as $path) {
        expect($response->getContent())->toContain('(' . PageCatalogue::url($path) . ')');
    }
})->with(['/llms.txt', '/llms-full.txt']);

it('says who makes the product and how to reach them', function (): void {
    get('/about')
        ->assertOk()
        ->assertSee('property inspection software')
        ->assertSee('KZN2026 (PTY) Ltd')
        ->assertSee('https://zekini.co.za');
});

it('opens robots and names the sitemap while the site is indexable', function (): void {
    get('/robots.txt')
        ->assertOk()
        ->assertSee("Disallow:\n", false)
        ->assertSee('Sitemap: ' . PageCatalogue::url('/sitemap.xml'), false);

    get('/')->assertHeaderMissing('X-Robots-Tag');
});

it('turns everything off together when the declared state is noindex', function (): void {
    config(['discoverability.indexing' => 'noindex']);

    get('/')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertDontSee('application/ld+json', false);
    get('/robots.txt')->assertSee('not to be indexed yet');
    get('/sitemap.xml')->assertNotFound();
    get('/llms.txt')->assertNotFound();
    get('/llms-full.txt')->assertNotFound();
});

it('answers an unknown address with 404', function (string $path): void {
    get($path)->assertNotFound();
})->with(['/nope', '/pricing', '/sign', '/brand/extra']);

it('still opens the app on its own addresses', function (string $path): void {
    get($path)->assertOk()->assertSee('window.__PROPERTYTRAIL_BOOTSTRAP__', false);
})->with(['/app', '/app/properties', '/login', '/brand', '/capture', '/sign/abc123', '/wall']);

it('keeps the app and its private links out of search results even on an indexable site', function (string $path): void {
    get($path)
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertDontSee('rel="canonical"', false);
})->with(['/app', '/login', '/capture', '/sign/abc123', '/wall']);

it('gives a public page its own canonical address and no robots tag', function (): void {
    get('/faq')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="' . PageCatalogue::url('faq') . '">', false)
        ->assertDontSee('name="robots"', false);
});

it('renders a verification tag only when its token is set', function (): void {
    get('/')->assertDontSee('google-site-verification')->assertDontSee('msvalidate.01');

    config(['discoverability.verification' => ['google' => 'g-token', 'bing' => 'b-token']]);

    get('/')
        ->assertSee('<meta name="google-site-verification" content="g-token">', false)
        ->assertSee('<meta name="msvalidate.01" content="b-token">', false);
});

it('keeps analytics off outside production or without a well-formed ID', function (string $env, ?string $id): void {
    app()->detectEnvironment(fn(): string => $env);
    config(['services.ga4.measurement_id' => $id]);

    expect(Ga4Tag::measurementId())->toBeNull();
    get('/')->assertDontSee('googletagmanager');
    get('/privacy')->assertDontSee('Google Analytics');
})->with([
    ['testing',    'G-ABC1234'],
    ['production', null],
    ['production', "G-1');alert(1)//"],
]);

it('asks for consent, allows the tag and names it in the privacy notice in production', function (): void {
    app()->detectEnvironment(fn(): string => 'production');
    config(['services.ga4.measurement_id' => 'G-ABC1234']);

    $response = get('/')->assertOk()->assertSee('data-consent="yes"', false);
    preg_match(
        '#<script>(\(function\(\)\{var k=\'propertytrail-analytics\'.*?)</script>#s',
        (string) $response->getContent(),
        $match,
    );

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain("'sha256-" . base64_encode(hash('sha256', $match[1], true)) . "'")
        ->toContain("connect-src 'self' https://*.google-analytics.com");

    get('/privacy')->assertSee('Google Analytics 4');
    get('/app')->assertDontSee('googletagmanager');
});
