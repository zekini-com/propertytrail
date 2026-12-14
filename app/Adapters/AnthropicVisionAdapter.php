<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Contracts\Adapters\AiVisionAdapterInterface;
use App\Support\AiConcernReader;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Anthropic Messages API, called with a key from config/ai.php. Sends only the room's name and photos.
 * The system prompt is under the model's cacheable minimum, so it carries no cache_control (docs/ai-inference.md).
 */
final class AnthropicVisionAdapter implements AiVisionAdapterInterface
{
    private const SYSTEM = <<<'TEXT'
        You help a property manager look through a tenant's photos of one room. List possible concerns a person
        should check: damage, wear, dirt, missing items, leaks, mould or anything that looks unsafe.
        You only point at what is visible. You never say who is at fault, never judge liability, deposits,
        insurance claims or legal matters, and never say a property is safe. Say how sure you are.
        Answer with a JSON array only, no other text. Each item: {"concern": "short plain sentence", "confidence": 0-100}.
        Answer [] when you see nothing to check.
        TEXT;

    public function configured(): bool
    {
        return (string) config('ai.providers.anthropic.key') !== '';
    }

    public function model(): string
    {
        return (string) config('ai.providers.anthropic.model');
    }

    public function review(string $roomName, array $photos): array
    {
        $content = [];

        foreach ($photos as $photo) {
            $content[] = [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $photo['mime'],
                    'data' => base64_encode($photo['bytes']),
                ],
            ];
        }

        $content[] = ['type' => 'text', 'text' => 'Room: ' . $roomName];

        // ai-cache: below-minimum (the system prompt is about 120 tokens, under the 512-token cacheable minimum).
        $response = Http::withHeaders([
            'x-api-key' => (string) config('ai.providers.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])
            ->acceptJson()
            ->asJson()
            ->timeout(60)
            ->post(rtrim((string) config('ai.providers.anthropic.url'), '/') . '/v1/messages', [
                'model' => $this->model(),
                'max_tokens' => 1024,
                'system' => self::SYSTEM,
                'messages' => [['role' => 'user', 'content' => $content]],
            ]);

        if ($response->failed()) {
            // The status only: a body can echo the request.
            throw new RuntimeException('The AI provider answered ' . $response->status() . '.');
        }

        return AiConcernReader::read($this->answerText($response));
    }

    private function answerText(Response $response): string
    {
        $text = '';
        $blocks = $response->json('content');

        foreach (is_array($blocks) ? $blocks : [] as $block) {
            $text .= is_array($block) && ($block['type'] ?? null) === 'text' ? (string) ($block['text'] ?? '') : '';
        }

        return $text;
    }
}
