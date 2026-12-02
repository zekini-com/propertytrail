<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CaptureSignOff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CaptureSignOffRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'signer_name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string'],
            'content_hash' => ['required', 'string', 'size:64'],
            'declaration_version' => ['required', 'string', 'max:32'],
            'confirm_identity' => ['accepted'],
            'confirm_accuracy' => ['accepted'],
            'confirm_effect' => ['accepted'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
            // Agrees with the recorded condition, agrees with comments, or disputes findings.
            'position' => ['sometimes', 'nullable', 'string', Rule::in(CaptureSignOff::POSITIONS)],
            'disputed_issues' => ['sometimes', 'array', 'max:50'],
            'disputed_issues.*' => ['string', 'max:40'],
            'selfie' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/heic,image/heif',
                'max:10240',
            ],
            'selfie_taken_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
