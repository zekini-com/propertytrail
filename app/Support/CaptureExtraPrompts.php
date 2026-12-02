<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The optional extra photos a room can ask for beyond the four corners, by room type.
 * Every prompt is optional: capture is never blocked on them, to avoid camera fatigue.
 */
final class CaptureExtraPrompts
{
    /** @var array<string, string> */
    private const LABELS = [
        'floor' => 'Floor',
        'ceiling' => 'Ceiling',
        'windows' => 'Windows',
        'doors' => 'Doors',
        'cupboards' => 'Cupboards',
        'countertops' => 'Countertops',
        'sink' => 'Sink',
        'appliances' => 'Appliances',
    ];

    /** @var array<string, list<string>> prompts beyond the shared floor, ceiling, windows and doors */
    private const BY_ROOM_TYPE = [
        'kitchen' => ['cupboards', 'countertops', 'sink', 'appliances'],
        'bathroom' => ['cupboards', 'sink'],
        'bedroom' => ['cupboards'],
    ];

    /** Rooms outdoors have no ceiling, windows or doors to ask about. */
    private const OUTDOOR_TYPES = ['outdoor'];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? ucfirst($key);
    }

    /**
     * @return list<array{key: string, label: string, optional: bool}>
     */
    public static function for(?string $roomType): array
    {
        $type = $roomType ?? 'other';
        $keys = in_array($type, self::OUTDOOR_TYPES, true)
            ? ['floor']
            : ['floor', 'ceiling', 'windows', 'doors', ...(self::BY_ROOM_TYPE[$type] ?? [])];

        $prompts = [];

        foreach ($keys as $key) {
            $prompts[] = ['key' => $key, 'label' => self::LABELS[$key], 'optional' => true];
        }

        return $prompts;
    }
}
