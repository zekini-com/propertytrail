<?php

declare(strict_types=1);

namespace App\Support;

use Zekini\AppChrome\EnvironmentLabel;

/**
 * What each kind of export carries outside production (standards docs/environment-label.md rule 5), in one place.
 * The words come from zekini/app-chrome. On production every method hands back what it was given, and stamping
 * twice changes nothing, because framework mail passes both the mailer and the Fleet Mail adapter.
 */
final class EnvironmentStamp
{
    /** A subject, title, message or filename with the short tag in front: "[STG] PT-000001-V1.pdf". */
    public static function tagged(string $text): string
    {
        $tag = EnvironmentLabel::tag();

        return $tag === '' || str_starts_with($text, $tag) ? $text : $tag . ' ' . $text;
    }

    /** A plain text email body, signed off with the label. */
    public static function text(string $text): string
    {
        $label = EnvironmentLabel::text();

        return $label === '' || str_contains($text, $label) ? $text : rtrim($text) . "\n\n" . $label . "\n";
    }

    /** An HTML email body, signed off with the label. */
    public static function html(string $html): string
    {
        $label = e(EnvironmentLabel::text());

        if ($label === '' || str_contains($html, $label)) {
            return $html;
        }

        $line = '<p>' . $label . '</p>';
        $end = strripos($html, '</body>');

        return $end === false ? $html . $line : substr_replace($html, $line, $end, 0);
    }

    /** @return array<string, string> */
    public static function headers(): array
    {
        $environment = EnvironmentLabel::environment();

        return $environment === null ? [] : ['X-Environment' => $environment];
    }

    /** @return array{environment?: string} */
    public static function fields(): array
    {
        $environment = EnvironmentLabel::environment();

        return $environment === null ? [] : ['environment' => $environment];
    }
}
