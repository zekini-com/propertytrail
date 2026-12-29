<?php

declare(strict_types=1);

use App\Adapters\AegisAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['services.aegis' => ['url' => 'https://aegis.test/', 'token' => 'aegis-token', 'timeout' => 30]]);
});

it('sends a photo as a file and text as untrusted data, and passes a clean verdict', function (): void {
    Http::fake(['aegis.test/v1/inspect' => Http::response(['verdict' => 'clean', 'sha256' => hash('sha256', 'jpeg')])]);
    $aegis = new AegisAdapter();

    expect($aegis->photo('evidence-link-1', 'jpeg'))->toBeNull()->and($aegis->text('area-room-2', 'Hall'))->toBeNull();

    Http::assertSent(
        static fn(Request $request): bool => (
            $request->hasFile('file', 'jpeg', 'photo.jpg') && $request->hasHeader('Authorization', 'Bearer aegis-token')
        ),
    );
    Http::assertSent(
        static fn(Request $request): bool => (
            $request->isJson()
            && $request['ref'] === 'area-room-2'
            && $request['segments'] === [['role' => 'untrusted_data', 'source' => 'tenant', 'text' => 'Hall']]
        ),
    );
});

it('holds a blocked photo and one that cannot be read', function (array $reply, int $status, string $reason): void {
    Http::fake(['aegis.test/*' => Http::response($reply, $status)]);

    expect(new AegisAdapter()->photo('evidence-link-1', 'jpeg'))->toBe($reason);
})->with([
    'block' => [['verdict' => 'block', 'reason' => null], 200, 'block'],
    'unreadable' => [['verdict' => 'failed', 'reason' => 'unsupported'], 200, 'unsupported'],
    'too large' => [['verdict' => 'failed', 'reason' => 'too_large'], 413, 'too_large'],
    'block in the envelope' => [
        ['meta' => [], 'request' => [], 'data' => ['verdict' => 'block', 'reason' => null], 'error' => null],
        200,
        'block',
    ],
    'too large in the envelope' => [
        ['data' => null, 'error' => ['extra' => ['verdict' => 'failed', 'reason' => 'too_large']]],
        413,
        'too_large',
    ],
]);

it('passes a clean verdict inside the fleet envelope', function (): void {
    Http::fake(['aegis.test/*' => Http::response([
        'meta' => [],
        'request' => [],
        'data' => ['verdict' => 'clean', 'sha256' => hash('sha256', 'jpeg')],
        'error' => null,
    ])]);
    $aegis = new AegisAdapter();

    expect($aegis->photo('evidence-link-1', 'jpeg'))->toBeNull()->and($aegis->text('area-room-2', 'Hall'))->toBeNull();
});

it('throws when there is no usable verdict', function (array $reply, int $status): void {
    Http::fake(['aegis.test/*' => Http::response($reply, $status)]);

    expect(static fn() => new AegisAdapter()->photo('evidence-link-1', 'jpeg'))->toThrow(RuntimeException::class);
})->with([
    'dependency down' => [['verdict' => 'failed', 'reason' => 'dependency_down'], 200],
    'still pending' => [['verdict' => 'failed', 'reason' => 'pending'], 202],
    'clean on an error status' => [['verdict' => 'clean', 'sha256' => hash('sha256', 'jpeg')], 500],
    'clean for another file' => [['verdict' => 'clean', 'sha256' => hash('sha256', 'other')], 200],
    'no verdict' => [['ok' => true], 200],
    'bad token' => [['message' => 'Unauthenticated.'], 401],
    'envelope with an error beside clean data' => [
        [
            'data' => ['verdict' => 'clean', 'sha256' => hash('sha256', 'jpeg')],
            'error' => ['code' => 'server_error', 'extra' => null],
        ],
        200,
    ],
    'envelope with an error that says clean' => [
        [
            'data' => null,
            'error' => ['extra' => ['verdict' => 'clean', 'sha256' => hash('sha256', 'jpeg')]],
        ],
        200,
    ],
    'envelope without a verdict' => [['data' => [], 'error' => null], 200],
    'envelope clean for another file' => [
        ['data' => ['verdict' => 'clean', 'sha256' => hash('sha256', 'other')], 'error' => null],
        200,
    ],
]);

it('throws when Aegis cannot be reached or is not set up', function (): void {
    Http::fake(static fn() => throw new ConnectionException('down'));
    $aegis = new AegisAdapter();

    expect(static fn() => $aegis->text('area-room-2', 'Hall'))->toThrow(ConnectionException::class);

    config(['services.aegis.token' => null]);
    expect($aegis->configured())
        ->toBeFalse()
        ->and(static fn() => $aegis->text('area-room-2', 'Hall'))
        ->toThrow(RuntimeException::class, 'Aegis is not configured.');
});
