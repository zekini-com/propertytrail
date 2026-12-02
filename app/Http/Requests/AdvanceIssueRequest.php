<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CaptureIssueProgress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdvanceIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(CaptureIssueProgress::STEPS)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
