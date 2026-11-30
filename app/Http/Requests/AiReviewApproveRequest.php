<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AiReviewFlag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AiReviewApproveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(AiReviewFlag::KINDS)],
            'note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }
}
