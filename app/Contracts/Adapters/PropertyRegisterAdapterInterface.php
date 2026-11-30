<?php

declare(strict_types=1);

namespace App\Contracts\Adapters;

interface PropertyRegisterAdapterInterface
{
    /**
     * Reads one company's whole property register from Fleet Accounting, with that company's own credentials.
     * Throws when the request fails; a body that came back is returned as it is, to be checked by the caller.
     *
     * @param array{client_id: string, client_secret: string, scope?: string|null} $client
     * @return array<string, mixed>
     */
    public function pull(array $client): array;
}
