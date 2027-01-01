<?php

declare(strict_types=1);

use App\Contracts\Adapters\MailAdapterInterface;
use App\Contracts\Adapters\PushAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Jobs\SendPulseEventJob;
use App\Services\PdfRenderer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Zekini\AppChrome\Outbound\Recipient;
use Zekini\AppChrome\Outbound\Tester;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function onStaging(): void
{
    config(['app-chrome.environment' => 'staging', 'app-chrome.data' => 'anonymised']);
}

function listTesters(string ...$addresses): void
{
    foreach ($addresses as $address) {
        Tester::query()->create(['address' => Recipient::normalise($address), 'added_by' => 'a test']);
    }
}

function fakeFleet(): void
{
    Cache::flush();
    config([
        'services.fleet_mail.url' => 'http://mail.test',
        'services.whatsapp.url' => 'http://whatsapp.test',
        'services.push.url' => 'http://push.test',
        'pulse-sdk.base_url' => 'http://pulse.test',
    ]);
    Http::fake([
        '*/oauth/token' => Http::response(['access_token' => 'tok']),
        '*' => Http::response(['data' => []], 202),
    ]);
}

/** @return array<string, mixed> */
function sentTo(string $url): array
{
    /** @var Request $request */
    $request = Http::recorded(static fn(Request $request): bool => $request->url() === $url)->last()[0];

    return [...$request->data(), 'header' => $request->header('X-Environment')];
}

function lastFrameworkEmail(): Email
{
    return Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
}

function sendFleetMail(): void
{
    app(MailAdapterInterface::class)->send([
        'idempotency_key' => 'k',
        'to' => 'a@example.test',
        'subject' => 'Your report',
        'text' => 'Attached.',
        'html' => '<html><body><p>Attached.</p></body></html>',
        'attachments' => [['filename' => 'PT-1.pdf', 'content_type' => 'application/pdf', 'content' => 'eA==']],
    ]);
}

it('opens every page with the bar outside production', function (string $path, int $status): void {
    onStaging();

    $html = (string) get($path)->assertStatus($status)->assertHeader('X-Environment', 'staging')->getContent();

    expect($html)
        ->toMatch('/<body[^>]*>\s*<div data-zekini-env-label/')
        ->toContain('STAGING · anonymised data')
        ->toMatch('/<title[^>]*>\[STG\] /')
        ->and(substr_count($html, 'data-zekini-env-label'))
        ->toBe(1);
})->with([
    'the home page' => ['/', 200],
    'a legal page' => ['/terms', 200],
    'the app' => ['/app', 200],
    'sign-in' => ['/login', 200],
    'the tenant capture' => ['/capture', 200],
    'the wall display' => ['/wall', 200],
    'an unknown address' => ['/no-such-page', 404],
    'a dead report link' => ['/r/unknown-token', 404],
]);

it('labels the maintenance page', function (): void {
    onStaging();
    artisan('down');

    try {
        get('/')->assertStatus(503)->assertSee('data-zekini-env-label', false);

        // The file driver would take every other parallel test down with this one.
        expect(storage_path('framework/down'))->not->toBeFile();
    } finally {
        artisan('up');
    }
});

it('shows nothing at all on production', function (string $path): void {
    get($path)
        ->assertHeaderMissing('X-Environment')
        ->assertDontSee('data-zekini-env-label', false)
        ->assertDontSee('--env-bar', false)
        ->assertDontSee('<title>[', false);
})->with(['/', '/app', '/no-such-page', '/r/unknown-token']);

it('shows the label on a DR box that runs as production', function (): void {
    config(['app-chrome.environment' => 'dr', 'app-chrome.data' => 'live']);

    get('/')->assertSee('DR · live data')->assertSee('<title>[DR] ', false);
});

it('ends the app shell and the error pages in the shared footer line', function (): void {
    $line = now()->year . ' KZN2026 (PTY) Ltd';

    get('/app')->assertOk()->assertSee('"siteFooter":"\u00a9 ' . $line, false);
    get('/no-such-page')->assertNotFound()->assertSee('data-zekini-footer', false)->assertSee($line);
});

it('names the environment on API answers and in the v2 envelope', function (): void {
    getJson('/api/v1/health')->assertHeaderMissing('X-Environment');

    onStaging();

    getJson('/api/v1/health')->assertHeader('X-Environment', 'staging');
    getJson('/api/v2/health')->assertHeader('X-Environment', 'staging')->assertJsonPath('meta.environment', 'staging');
});

it('labels every page of a PDF, and leaves a production PDF alone', function (): void {
    $html = '<html><body><p>One</p><p style="page-break-before: always">Two</p></body></html>';
    // Each label is one text draw at its own size; the page streams are compressed.
    $draws = static function (string $pdf): int {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $text = implode("\n", array_map(static fn(string $raw): string => (string) @gzuncompress($raw), $streams[1]));

        return preg_match_all('#/F\d+ (?:8|28)(?:\.0+)? Tf#', $text);
    };

    expect($draws(app(PdfRenderer::class)->render($html)))->toBe(0);

    onStaging();

    expect($draws(app(PdfRenderer::class)->render($html)))->toBe(4);
});

it('puts the tag in front of a downloaded filename', function (): void {
    onStaging();

    get('/sample-report/download')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="[STG] propertytrail-sample-report.pdf"');
});

it('labels a Fleet Mail send, its body and its attachment', function (): void {
    fakeFleet();
    sendFleetMail();

    expect(sentTo('http://mail.test/api/v1/instructions'))
        ->subject->toBe('Your report')
        ->body->toBe(['text' => 'Attached.', 'html' => '<html><body><p>Attached.</p></body></html>'])
        ->header->toBe([]);

    onStaging();
    listTesters('a@example.test');
    sendFleetMail();

    expect(sentTo('http://mail.test/api/v1/instructions'))
        ->subject->toBe('[STG] Your report')
        ->body->toBe([
            'text' => "Attached.\n\nSTAGING · anonymised data\n",
            'html' => '<html><body><p>Attached.</p><p>STAGING · anonymised data</p></body></html>',
        ])
        ->attachments->{0}->filename->toBe('[STG] PT-1.pdf')
        ->header->toBe(['staging']);
});

it('labels framework mail once, whichever mailer carries it', function (): void {
    fakeFleet();
    onStaging();
    listTesters('a@example.test');

    foreach (['array', 'fleet_mail'] as $mailer) {
        Mail::mailer($mailer)->raw('hello', static function ($message): void {
            $message->to('a@example.test')->subject('Hi');
        });
    }

    expect(lastFrameworkEmail()->getSubject())
        ->toBe('[STG] Hi')
        ->and((string) lastFrameworkEmail()->getTextBody())
        ->toBe("hello\n\nSTAGING · anonymised data\n");
    expect(sentTo('http://mail.test/api/v1/instructions'))
        ->subject->toBe('[STG] Hi')
        ->body->text->toBe("hello\n\nSTAGING · anonymised data\n");
});

it('labels WhatsApp, push and Pulse events', function (): void {
    fakeFleet();
    onStaging();
    listTesters('+27000000000', 'p1');

    app(WhatsAppAdapterInterface::class)->sendMessage('k', '+27000000000', 'Please sign');
    app(PushAdapterInterface::class)->notifyParticipant('k', 'p1', 'Reminder', 'Body', 'http://x.test');
    new SendPulseEventJob('report_locked', ['id' => 1], 'u1', now()->toIso8601String())->handle();

    expect(sentTo('http://whatsapp.test/api/v1/instructions')['template']['variables'])
        ->toBe(['[STG] Please sign'])
        ->and(sentTo('http://push.test/api/v1/instructions')['payload']['title'])
        ->toBe('[STG] Reminder')
        ->and(sentTo('http://pulse.test/api/events')['properties'])
        ->toBe(['id' => 1, 'environment' => 'staging'])
        ->and(sentTo('http://pulse.test/api/events')['header'])
        ->toBe(['staging']);
});
