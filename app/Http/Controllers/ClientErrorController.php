<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Writes one ERROR line for an error in somebody's browser; the daily log sweep files it as a card (standards
 * docs/frontend-testing.md). Anybody can post here, so the text is put on one line, which cannot forge a second log
 * entry, and cut. Signing, report and invitation links carry their token in the path, and capture links in the
 * fragment: neither is ever logged.
 */
final class ClientErrorController extends Controller
{
    private const array KINDS = ['error', 'unhandledrejection', 'console.error'];

    public function __invoke(Request $request): Response
    {
        $kind = $this->clean($request->input('kind'));
        $message = mb_substr($this->clean($request->input('message')), 0, 300);
        $path = mb_substr((string) preg_replace('/[^\w\/.\-\[\]]/', '', $this->clean($request->input('url'))), 0, 100);

        if ($message !== '') {
            Log::error(sprintf(
                'ClientError: %s: %s (page %s)',
                in_array($kind, self::KINDS, true) ? $kind : 'error',
                $message,
                $path,
            ));
        }

        return response()->noContent();
    }

    private function clean(mixed $text): string
    {
        if (!is_string($text)) {
            return '';
        }

        return trim((string) preg_replace(
            ['/[\s[:cntrl:]]+/', '~(https?://[^\s?#]+)[?#]\S*~i', '~/(sign|r|invitations)/[^\s/?#:]+~i'],
            [' ', '$1', '/$1/[token]'],
            mb_scrub($text),
        ));
    }
}
