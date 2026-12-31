<?php

declare(strict_types=1);

use App\Contracts\Adapters\MailAdapterInterface;
use App\Contracts\Adapters\PushAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Zekini\AppChrome\Outbound\OutboundBlocked;
use Zekini\AppChrome\Outbound\Tester;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// PTR-102 (standards docs/environment-label.md rule 7): outside production, sends reach allowlisted testers only.

beforeEach(function (): void {
    Cache::flush();
    config([
        'app-chrome.environment' => 'staging',
        'app-chrome.data' => 'live',
        'services.fleet_mail.url' => 'http://mail.test',
        'services.whatsapp.url' => 'http://whatsapp.test',
        'services.push.url' => 'http://push.test',
    ]);
    Http::fake([
        '*/oauth/token' => Http::response(['access_token' => 'tok']),
        '*' => Http::response(['data' => []], 202),
    ]);
});

dataset('sends', [
    'Fleet Mail' => [
        'tenant@example.test',
        static fn() => app(MailAdapterInterface::class)->send([
            'idempotency_key' => 'k',
            'to' => 'tenant@example.test',
            'subject' => 'Your report',
            'text' => 'Attached.',
        ]),
    ],
    'framework mail' => [
        'tenant@example.test',
        static fn() => Mail::mailer('fleet_mail')->raw('hello', static function ($message): void {
            $message->to('tenant@example.test')->subject('Hi');
        }),
    ],
    'WhatsApp' => [
        '27000000000',
        static fn() => app(WhatsAppAdapterInterface::class)->sendMessage('k', '+27 00 000 0000', 'Please sign'),
    ],
    'push' => [
        'participant-1',
        static fn() => app(PushAdapterInterface::class)->notifyParticipant(
            'k',
            'participant-1',
            'Reminder',
            'Body',
            'http://x.test',
        ),
    ],
]);

it('sends nothing to somebody who is not a tester', function (string $address, Closure $send): void {
    expect($send)->toThrow(OutboundBlocked::class);

    Http::assertNothingSent();
})->with('sends');

it('sends to a tester', function (string $address, Closure $send): void {
    Tester::query()->create(['address' => $address, 'added_by' => 'a test']);

    $send();

    Http::assertSent(static fn($request): bool => str_ends_with($request->url(), '/api/v1/instructions'));
})->with('sends');

it('sends to anybody on production', function (string $address, Closure $send): void {
    config(['app-chrome.environment' => null, 'app-chrome.data' => null]);

    $send();

    Http::assertSent(static fn($request): bool => str_ends_with($request->url(), '/api/v1/instructions'));
})->with('sends');

it('lets only the named people edit the list, whatever their role in an organisation', function (): void {
    ['user' => $manager] = tenantUser('manager');
    ['user' => $admin] = tenantUser('admin');
    $manager->forceFill(['email_verified_at' => now()])->save();
    $admin->forceFill(['email_verified_at' => now()])->save();
    config(['services.outbound_testers.managers' => [strtolower($manager->email)]]);

    actingAs($admin)->post('/app-chrome/testers', ['address' => 'me@example.test'])->assertForbidden();
    expect(Tester::query()->count())->toBe(0);

    actingAs($manager)->post('/app-chrome/testers', ['address' => 'Me@Example.test'])->assertRedirect();
    expect(Tester::query()->sole())->address->toBe('me@example.test')->added_by->toBe($manager->email);

    $manager->forceFill(['email_verified_at' => null])->save();
    actingAs($manager)->post('/app-chrome/testers', ['address' => 'two@example.test'])->assertForbidden();
});

it('says so in the bar, and has no such page on production', function (): void {
    get('/')->assertSee('messages go only to allowlisted testers');
    get('/app-chrome/testers')->assertOk();

    config(['app-chrome.environment' => null, 'app-chrome.data' => null]);

    get('/')->assertDontSee('allowlisted testers');
    get('/app-chrome/testers')->assertNotFound();
});
