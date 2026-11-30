<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class LayoutRoomRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'floor_level' => ['sometimes', 'nullable', 'integer', 'min:-5', 'max:50'],
            'adjoins_area_room_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
