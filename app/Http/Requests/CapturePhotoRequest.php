<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\CaptureExtraPrompts;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

final class CapturePhotoRequest extends FormRequest
{
    /** Records why a phone's photo was refused: the failed fields and the file's type and size, never its content. */
    protected function failedValidation(Validator $validator): void
    {
        $file = $this->file('file');

        Log::warning('Capture photo refused.', [
            'errors' => $validator->errors()->toArray(),
            'file_mime' => $file?->getMimeType(),
            'file_client_mime' => $file?->getClientMimeType(),
            'file_size' => $file?->getSize(),
            'file_error' => $file?->getError(),
            'content_type' => $this->header('Content-Type'),
            'content_length' => $this->header('Content-Length'),
            'body_bytes' => strlen($this->getContent()),
            'field_names' => array_keys($this->all()),
        ]);

        parent::failedValidation($validator);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $roomKey = ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'];

        return [
            'file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/heic,image/heif',
                'max:10240',
            ],
            // Either a room that exists, or the tenant's own key and name for a new one.
            'area_room_id' => ['required_without:room_key', 'nullable', 'integer'],
            'room_key' => $roomKey,
            'room_name' => ['required_with:room_key', 'nullable', 'string', 'max:80'],
            'room_outdoor' => ['sometimes', 'boolean'],
            'adjoins_area_room_id' => ['sometimes', 'nullable', 'integer'],
            'adjoins_room_key' => $roomKey,
            'corner' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:99'],
            'shot' => ['sometimes', 'nullable', 'string', 'in:corner,nearest,extra,closeup,detail'],
            // Which optional extra prompt a "detail" photo answers: floor, ceiling, cupboards and so on.
            'detail' => ['sometimes', 'nullable', 'string', Rule::in(CaptureExtraPrompts::keys())],
            'floor_level' => ['sometimes', 'nullable', 'integer', 'min:-5', 'max:50'],
            'heading' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:359'],
            'tilt' => ['sometimes', 'nullable', 'integer', 'min:-90', 'max:90'],
            'issue_key' => $roomKey,
            'taken_at' => ['sometimes', 'nullable', 'date'],
            // Set when the photo answers a follow-up request a person approved.
            'ai_flag_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
