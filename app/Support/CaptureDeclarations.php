<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What a tenant declares when signing off their capture. The wording is versioned and
 * stored with every sign-off, so a later change never rewrites what someone agreed to.
 * Wording approved by the owner on 2026-12-02; still to be checked by a South African property attorney.
 */
final class CaptureDeclarations
{
    public const VERSION = 'v2-2026-12-02';

    public const IDENTITY = 'identity';

    public const ACCURACY = 'accuracy';

    public const EFFECT = 'effect';

    /** @return list<array{key: string, text: string}> */
    public static function for(string $tenantName): array
    {
        $name = trim($tenantName) === '' ? 'the tenant named on this lease' : trim($tenantName);

        return [
            [
                'key' => self::IDENTITY,
                'text' =>
                    "I am {$name}, the tenant on this lease, or I am authorised to inspect for them. "
                        . 'I took these photos and wrote these notes myself at this property.',
            ],
            [
                'key' => self::ACCURACY,
                'text' =>
                    'This record shows what I saw and reported when I inspected the property. '
                        . 'It is accurate to the best of my knowledge.',
            ],
            [
                'key' => self::EFFECT,
                'text' =>
                    'Signing this record does not mean I agree to pay for any damage or accept responsibility '
                        . 'for any defect in it. I agree to sign electronically.',
            ],
        ];
    }
}
