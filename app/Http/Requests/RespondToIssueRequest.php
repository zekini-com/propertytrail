<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CaptureIssueResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RespondToIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'response' => ['required', 'string', Rule::in(CaptureIssueResponse::RESPONSES)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
