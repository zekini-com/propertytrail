<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function (): void {
    config([
        'services.fleet_mail.url' => 'https://mailer.test',
        'services.fleet_mail.client_id' => 'id',
        'services.fleet_mail.client_secret' => 'secret',
        'services.fleet_mail.credential_ref' => 'ref',
        'services.fleet_mail.sender_address' => 'no-reply@propertytrail.test',
    ]);
    Cache::flush();
});

it('sends framework mail through Fleet Mail with a machine token', function (): void {
    Http::fake([
        'mailer.test/oauth/token' => Http::response(['access_token' => 'tok']),
        'mailer.test/api/v1/instructions' => Http::response(['data' => ['id' => 'm1']], 201),
    ]);

    Mail::mailer('fleet_mail')->raw('hello', static function ($message): void {
        $message->to('a@example.test')->cc('b@example.test')->subject('Hi');
    });

    Http::assertSent(
        static fn(Request $request): bool => (
            str_ends_with($request->url(), '/oauth/token')
            && $request['scope'] === 'machine:api'
        ),
    );

    foreach (['a@example.test', 'b@example.test'] as $address) {
        Http::assertSent(
            static fn(Request $request): bool => (
                str_ends_with($request->url(), '/api/v1/instructions')
                && $request->hasHeader('Authorization', 'Bearer tok')
                && $request['subject'] === 'Hi'
                && $request['body']['text'] === 'hello'
                && $request['recipients'] === [['address' => $address]]
                && $request['sender']['address'] === 'no-reply@propertytrail.test'
                && $request['provider']['credential_ref'] === 'ref'
            ),
        );
    }
});

it('fails the send and drops the cached token when Fleet Mail rejects it', function (): void {
    Cache::put('fleet_token.fleet_mail.machine:api', 'stale', 60);
    Http::fake(['mailer.test/api/v1/instructions' => Http::response([], 401)]);

    expect(static fn() => Mail::mailer('fleet_mail')->raw('hello', static function ($message): void {
        $message->to('a@example.test')->subject('Hi');
    }))
        ->toThrow(TransportException::class);

    expect(Cache::has('fleet_token.fleet_mail.machine:api'))->toBeFalse();
});

it('keeps every direct provider mailer switched off', function (string $mailer): void {
    expect(config('mail.mailers.' . $mailer))->toBeNull();
})->with(['smtp', 'ses', 'postmark', 'resend', 'mailgun', 'sendmail', 'failover', 'roundrobin']);
