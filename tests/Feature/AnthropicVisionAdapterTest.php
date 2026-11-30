<?php

declare(strict_types=1);

use App\Adapters\AnthropicVisionAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'ai.providers.anthropic.key' => 'sk-test',
        'ai.providers.anthropic.url' => 'https://anthropic.test',
        'ai.providers.anthropic.model' => 'claude-haiku-5-5',
    ]);
});

it('sends the room name and photos with the key in a header, and reads the concerns', function (): void {
    Http::fake(['anthropic.test/v1/messages' => Http::response([
        'content' => [[
            'type' => 'text',
            'text' => 'Here: [{"concern": "Cracked tile", "confidence": 150}, {"concern": "  "}, {"concern": "Stain", "confidence": 40}]',
        ]],
    ])]);

    $flags = new AnthropicVisionAdapter()->review('Kitchen', [['mime' => 'image/jpeg', 'bytes' => 'abc']]);

    expect($flags)->toBe([
        ['concern' => 'Cracked tile', 'confidence' => 100],
        ['concern' => 'Stain', 'confidence' => 40],
    ]);

    Http::assertSent(static function (Request $request): bool {
        $content = $request['messages'][0]['content'];

        return (
            $request->hasHeader('x-api-key', 'sk-test')
            && $request['model'] === 'claude-haiku-5-5'
            && $content[0]['source']['data'] === base64_encode('abc')
            && $content[1]['text'] === 'Room: Kitchen'
        );
    });
});

it('throws on a provider error or an unreadable answer, so the review fails closed', function (): void {
    Http::fake(['anthropic.test/v1/messages' => Http::sequence()
        ->push(['error' => 'x'], 529)
        ->push(['content' => [['type' => 'text', 'text' => 'no list here']]])]);

    $adapter = new AnthropicVisionAdapter();

    expect(static fn() => $adapter->review('Hall', []))
        ->toThrow(RuntimeException::class)
        ->and(static fn() => $adapter->review('Hall', []))
        ->toThrow(RuntimeException::class);
});

it('is not configured without a key, and the AI review is off by default', function (): void {
    config(['ai.providers.anthropic.key' => null]);

    expect(new AnthropicVisionAdapter()->configured())
        ->toBeFalse()
        ->and(include base_path('config/ai.php'))
        ->toHaveKey('review.enabled');
    expect((bool) config('ai.review.enabled'))->toBeFalse();
});
