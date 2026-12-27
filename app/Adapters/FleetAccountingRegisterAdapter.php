<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Contracts\Adapters\PropertyRegisterAdapterInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use Zekini\ApiContract\OutboundHeaders;

/**
 * Fleet Accounting's property register (docs/contracts/property-register.openapi.yaml). One OAuth
 * client_credentials client per owning company; the company comes from the client, never from the request.
 */
final class FleetAccountingRegisterAdapter implements PropertyRegisterAdapterInterface
{
    private const TOKEN_TTL_SECONDS = 3300;

    /** Waits between attempts, in milliseconds: long enough to outlast a short stall on the server (PTR-87). */
    private const array RETRY_WAITS = [5_000, 15_000, 30_000];

    public function pull(array $client): array
    {
        $response = Http::withHeaders(app(OutboundHeaders::class)->make())
            ->withToken($this->token($client))
            ->timeout(60)
            ->retry(self::RETRY_WAITS, when: self::isTransient(...), throw: false)
            ->acceptJson()
            ->get($this->url('/api/v1/machine/property-register'));

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey($client));
        }

        $body = $response->json();

        if (!$response->successful() || !is_array($body)) {
            // The status only: a failure body is not a snapshot.
            throw new RuntimeException(
                'Fleet Accounting did not return the property register (HTTP ' . $response->status() . ').',
            );
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    /** @param array{client_id: string, client_secret: string, scope?: string|null} $client */
    private function token(array $client): string
    {
        /** @var string $token */
        $token = Cache::remember($this->cacheKey($client), self::TOKEN_TTL_SECONDS, function () use ($client): string {
            $form = [
                'grant_type' => 'client_credentials',
                'client_id' => $client['client_id'],
                'client_secret' => $client['client_secret'],
            ];
            $scope = $client['scope'] ?? null;

            $response = Http::asForm()
                ->timeout(10)
                ->retry(self::RETRY_WAITS, when: self::isTransient(...), throw: false)
                ->post(
                    $this->url('/oauth/token'),
                    $scope === null || $scope === '' ? $form : [...$form, 'scope' => $scope],
                );
            $token = $response->successful() ? $response->json('access_token') : null;

            if (!is_string($token) || $token === '') {
                throw new RuntimeException(
                    'Could not obtain a property register token (HTTP ' . $response->status() . ').',
                );
            }

            return $token;
        });

        return $token;
    }

    /** No answer, or a server error. A refusal (4xx) is final. Both requests are safe to repeat. */
    private static function isTransient(Throwable $exception): bool
    {
        return (
            $exception instanceof ConnectionException
            || $exception instanceof RequestException
            && $exception->response->serverError()
        );
    }

    /** @param array{client_id: string, client_secret: string, scope?: string|null} $client */
    private function cacheKey(array $client): string
    {
        return 'property_register_token.' . hash('sha256', $client['client_id']);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.accounting.url'), '/') . $path;
    }
}
