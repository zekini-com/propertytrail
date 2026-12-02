<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CaptureRecordItem;
use App\Support\ConditionVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One meter reading, key count or inventory item the tenant records. */
final class CaptureRecordItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kind = (string) $this->input('kind');

        return [
            'kind' => ['required', 'string', Rule::in(CaptureRecordItem::KINDS)],
            'item_key' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'label' => [
                'required',
                'string',
                'max:80',
                match ($kind) {
                    CaptureRecordItem::METER => Rule::in(CaptureRecordItem::METERS),
                    CaptureRecordItem::KEYS => Rule::in(CaptureRecordItem::KEY_TYPES),
                    default => 'string',
                },
            ],
            'reading' => [$kind === CaptureRecordItem::METER ? 'required' : 'prohibited', 'string', 'max:40'],
            'expected_quantity' => [
                $kind === CaptureRecordItem::INVENTORY ? 'required' : 'prohibited',
                'integer',
                'min:0',
                'max:999',
            ],
            'actual_quantity' => [
                in_array($kind, [CaptureRecordItem::KEYS, CaptureRecordItem::INVENTORY], true)
                    ? 'required'
                    : 'prohibited',
                'integer',
                'min:0',
                'max:999',
            ],
            'condition' => [
                $kind === CaptureRecordItem::INVENTORY ? 'required' : 'prohibited',
                'string',
                Rule::in(ConditionVocabulary::keys()),
            ],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
