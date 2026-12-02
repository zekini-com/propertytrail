<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AcknowledgeTenantNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Never pre-filled by the app: staff write their own words, and no liability position is suggested.
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
