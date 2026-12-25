<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Contracts\Adapters\AiInputCheckInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Aegis, POST /v1/inspect (its docs/direct-callers.md). Fails closed: only a successful reply with the
 * verdict "clean" passes.
 */
final class AegisAdapter implements AiInputCheckInterface
{
    /** Failures about the input itself, so asking again will not help. Any other failure is an outage. */
    private const UNREADABLE = ['encrypted', 'unsupported', 'too_large', 'timeout'];

    public function configured(): bool
    {
        return (string) config('services.aegis.url') !== '' && (string) config('services.aegis.token') !== '';
    }

    public function photo(string $reference, string $jpeg): ?string
    {
        $sha256 = hash('sha256', $jpeg);
        $response = $this->request()->attach('file', $jpeg, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
        ])->post($this->url(), ['ref' => $reference, 'sha256' => $sha256]);
        $held = $this->heldReason($response);

        if ($held === null && $response->json('sha256') !== $sha256) {
            throw new RuntimeException('Aegis answered for a different file.');
        }

        return $held;
    }

    public function text(string $reference, string $text): ?string
    {
        return $this->heldReason($this
            ->request()
            ->asJson()
            ->post($this->url(), [
                'ref' => $reference,
                'segments' => [['role' => 'untrusted_data', 'source' => 'tenant', 'text' => $text]],
            ]));
    }

    private function heldReason(Response $response): ?string
    {
        $verdict = (string) $response->json('verdict');
        $reason = (string) $response->json('reason');

        if ($verdict === 'clean' && $response->ok()) {
            return null;
        }

        if ($verdict === 'block') {
            return 'block';
        }

        if ($verdict === 'failed' && in_array($reason, self::UNREADABLE, true)) {
            return $reason;
        }

        // The status only: a body can quote the input.
        throw new RuntimeException('Aegis gave no verdict (status ' . $response->status() . ').');
    }

    private function request(): PendingRequest
    {
        if (!$this->configured()) {
            throw new RuntimeException('Aegis is not configured.');
        }

        return Http::withToken((string) config('services.aegis.token'))
            ->acceptJson()
            ->timeout((int) config('services.aegis.timeout'));
    }

    private function url(): string
    {
        return rtrim((string) config('services.aegis.url'), '/') . '/v1/inspect';
    }
}
