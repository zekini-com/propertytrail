<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Contracts\Adapters\MailAdapterInterface;
use App\Support\EnvironmentStamp;
use App\Support\FleetServiceToken;
use Illuminate\Support\Facades\Http;
use Zekini\ApiContract\OutboundHeaders;
use Zekini\AppChrome\Outbound\Outbound;

/**
 * Fleet Mail: POST /api/v1/instructions (a self-contained send instruction),
 * machine bearer token. The caller passes the message; sender, provider and
 * bounce policy come from config.
 */
final class ZekiniMailAdapter implements MailAdapterInterface
{
    /**
     * @param  array{idempotency_key: string, to: string, subject: string, text: string, html?: string, attachments?: list<array{filename: string, content_type: string, content: string}>}  $payload
     * @return array<string, mixed>
     */
    public function send(array $payload): array
    {
        Outbound::check($payload['to']);

        $html = $payload['html'] ?? null;
        $instruction = [
            'idempotency_key' => $payload['idempotency_key'],
            'sender' => [
                'address' => config('services.fleet_mail.sender_address'),
                'name' => config('services.fleet_mail.sender_name'),
            ],
            'recipients' => [['address' => $payload['to']]],
            'subject' => EnvironmentStamp::tagged($payload['subject']),
            'body' => array_filter([
                'text' => EnvironmentStamp::text($payload['text']),
                'html' => $html === null ? null : EnvironmentStamp::html($html),
            ]),
            'provider' => [
                'name' => config('services.fleet_mail.provider'),
                'credential_ref' => config('services.fleet_mail.credential_ref'),
            ],
            'bounce_policy' => ['on_hard_bounce' => 'suppress', 'on_complaint' => 'suppress'],
        ];

        $attachments = $payload['attachments'] ?? [];

        if ($attachments !== []) {
            $instruction['attachments'] = array_map(static fn(array $file): array => [
                ...$file,
                'filename' => EnvironmentStamp::tagged($file['filename']),
            ], $attachments);
        }

        $response = Http::withHeaders(app(OutboundHeaders::class)->make())
            ->withToken(FleetServiceToken::for('fleet_mail'))
            ->timeout(15)
            ->acceptJson()
            ->post(rtrim((string) config('services.fleet_mail.url'), '/') . '/api/v1/instructions', $instruction);

        if ($response->status() === 401) {
            FleetServiceToken::forget('fleet_mail');
        }

        return $response->throw()->json() ?? [];
    }
}
