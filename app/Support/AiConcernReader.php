<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/** Reads the concerns out of a model's answer: a JSON list of short sentences with a confidence from 0 to 100. */
final class AiConcernReader
{
    /**
     * Throws when the answer holds no list at all, so a review fails closed rather than reading as "nothing found".
     *
     * @return list<array{concern: string, confidence: int}>
     */
    public static function read(string $text): array
    {
        $start = strpos($text, '[');
        $end = strrpos($text, ']');
        $decoded =
            $start === false || $end === false || $end < $start
                ? null
                : json_decode(substr($text, $start, $end - $start + 1), true);

        if (!is_array($decoded)) {
            throw new RuntimeException('The AI provider answer could not be read.');
        }

        $flags = [];

        foreach ($decoded as $item) {
            $flag = self::flag($item);

            if ($flag !== null) {
                $flags[] = $flag;
            }
        }

        return $flags;
    }

    /** @return array{concern: string, confidence: int}|null */
    private static function flag(mixed $item): ?array
    {
        if (!is_array($item)) {
            return null;
        }

        $concern = trim((string) ($item['concern'] ?? ''));

        return (
            $concern === ''
                ? null
                : [
                    'concern' => mb_substr($concern, 0, 500),
                    'confidence' => max(0, min(100, (int) ($item['confidence'] ?? 0))),
                ]
        );
    }
}
