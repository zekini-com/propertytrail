<?php

declare(strict_types=1);

use App\Support\Legal;
use App\Support\ThemeBoot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

/** The date a legal document states as effective, read from the published file itself (legal-terms.md §2.1). */
function statedEffectiveDate(string $file): CarbonImmutable
{
    preg_match('/^Effective (\d{1,2} [A-Z][a-z]{2} \d{4})/m', (string) file_get_contents(base_path($file)), $match);

    expect($match)->toHaveCount(2);

    return CarbonImmutable::parse($match[1]);
}

it('publishes the refund and cancellation policy readable without JavaScript', function (): void {
    $response = get('/refund-and-cancellation', ['Accept' => 'text/html'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertSee('PropertyTrail Refund and Cancellation Policy')
        ->assertSee('KZN2026 (PTY) Ltd')
        ->assertSee('2026/605478/07')
        ->assertSee('within 30 days')
        ->assertSee(Legal::REFUNDS_VERSION);

    expect($response->getContent())->toContain('<h1')->toContain('<h2');
});

it('serves all three legal pages as text, with headings, signed out', function (string $path): void {
    expect(get($path, ['Accept' => 'text/html'])->assertOk()->getContent())->toContain('<h1')->toContain('<h2');
})->with(['/terms', '/privacy', '/refund-and-cancellation']);

it('sends the short refund addresses to the policy', function (string $path): void {
    get($path)->assertStatus(301)->assertRedirect('/refund-and-cancellation');
})->with(['/refunds', '/cancellation']);

it('keeps each legal version constant on the date its page states as effective', function (
    string $file,
    string $version,
): void {
    expect($version)->toEndWith('-' . statedEffectiveDate($file)->format('Y-m-d'));
})->with([
    'terms' => [Legal::TERMS_FILE, Legal::TERMS_VERSION],
    'refunds' => [Legal::REFUNDS_FILE, Legal::REFUNDS_VERSION],
]);

it('ends every public server page in the public footer', function (string $path): void {
    $html = (string) get($path)->assertOk()->getContent();
    $footer = str($html)->after('<footer')->before('</footer>')->toString();

    expect($footer)
        ->toContain('href="/terms"')
        ->toContain('href="/privacy"')
        ->toContain('href="/refund-and-cancellation"')
        ->toContain('href="/brand"');
    expect(str($html)->after('<footer data-zekini-footer>')->before('</footer>')->toString())
        ->toContain('&copy; ' . now()->year . ' KZN2026 (PTY) Ltd');
})->with(['/', '/privacy', '/terms', '/refund-and-cancellation', '/faq', '/resources', '/help', '/sample-report']);

it('gives the page shell the icon, apple-touch and manifest links and the theme colour', function (): void {
    get('/')
        ->assertOk()
        ->assertSee('<link rel="icon" href="/favicon.ico" sizes="any">', false)
        ->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false)
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<meta name="theme-color" content="#0f172a">', false);
});

it('ships the files the head links and the brand page name', function (string $file): void {
    expect(file_exists(public_path($file)))->toBeTrue();
})->with([
    'favicon.ico',
    'favicon.svg',
    'icons/apple-touch-icon.png',
    'manifest.webmanifest',
    'lockup-horizontal.svg',
    'lockup-horizontal-on-ink.svg',
    'mark-mono.svg',
]);

it('sets the resolved theme before first paint, and the policy lets it run', function (string $path): void {
    $response = get($path)->assertOk()->assertSee(ThemeBoot::tag(), false);

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toMatch("/script-src [^;]*('unsafe-inline'|" . preg_quote(ThemeBoot::hashSource(), '/') . ')/');
})->with(['/', '/privacy', '/terms', '/refund-and-cancellation', '/faq', '/app', '/login', '/brand']);

it('lets the manifest load on the public pages', function (): void {
    expect((string) get('/')->headers->get('Content-Security-Policy'))->toContain("manifest-src 'self'");
});

it('marks the content tables on the home and resources pages as prose, not listings', function (string $path): void {
    $html = (string) get($path)->assertOk()->getContent();
    $tables = preg_match_all('/<table/', $html);

    expect($tables)
        ->toBeGreaterThan(0)
        ->and(preg_match_all('/<div class="prose"[^>]*>\s*<table/', $html))
        ->toBe($tables);
})->with(['/', '/resources']);

it('shows no machine date on the legal pages', function (string $path): void {
    $text = strip_tags((string) get($path)->assertOk()->getContent());

    expect(preg_match('/(?<![\w.-])\d{4}-\d{2}-\d{2}\b/', $text))->toBe(0);
})->with(['/privacy', '/terms', '/refund-and-cancellation']);

it('states colours only in the one token file', function (): void {
    $offenders = collect(File::allFiles(base_path('web/src')))
        ->filter(
            fn(SplFileInfo $file): bool => $file->getExtension() === 'css' && $file->getFilename() !== 'styles.css',
        )
        ->filter(
            fn(SplFileInfo $file): bool => (
                preg_match('/#[0-9a-fA-F]{6}\b|\b(?:rgba?|hsla?)\s*\(/', $file->getContents()) === 1
            ),
        )
        ->map(fn(SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)
        ->toBe([])
        ->and((string) file_get_contents(base_path('web/src/styles.css')))
        ->toContain('--mark:');
});
