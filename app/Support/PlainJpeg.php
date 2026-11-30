<?php

declare(strict_types=1);

namespace App\Support;

/** Re-encodes a photo as a plain JPEG, which drops camera metadata such as GPS before a photo leaves the app. */
final class PlainJpeg
{
    /** Null when the bytes are not an image this server can decode. */
    public static function from(?string $contents): ?string
    {
        if ($contents === null) {
            return null;
        }

        set_error_handler(static fn(): bool => true);

        try {
            $image = imagecreatefromstring($contents);
        } finally {
            restore_error_handler();
        }

        if ($image === false) {
            return null;
        }

        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();

        return $bytes === '' ? null : $bytes;
    }
}
