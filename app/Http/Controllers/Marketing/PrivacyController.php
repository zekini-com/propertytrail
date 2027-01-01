<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Ga4Tag;
use App\Support\Legal;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Throwable;

final class PrivacyController extends Controller
{
    public const TITLE = 'Privacy notice (POPIA)';

    public const DESCRIPTION = 'What personal information PropertyTrail processes, why, and the choices available to you.';

    /** Shown exactly while the tag can fire, so the notice never says more or less than the site does. */
    private const GA4_SECTION = <<<'MARKDOWN'
        ## Website analytics

        On our public website only, and only if you accept it, we use Google Analytics 4, provided by Google LLC, to measure traffic and improve the site. Google receives the pages you visit, your device and browser details and an approximate location, using cookies, and may process them outside South Africa. It does not run in the signed-in app or on tenant, signing or report links. To withdraw your consent, clear this site's data in your browser.
        MARKDOWN;

    public function __invoke(): Response
    {
        // For the "Do not count my visits" button, whose script the page's policy would refuse.
        $nonce = Vite::useCspNonce();

        return response()
            ->view('marketing.privacy', [
                'title' => self::TITLE,
                'description' => self::DESCRIPTION,
                'body' => Str::markdown(self::markdown(), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            ])
            ->withHeaders(PublicPage::headers($nonce));
    }

    public static function markdown(): string
    {
        try {
            $markdown = file_get_contents(base_path(Legal::PRIVACY_FILE));
        } catch (Throwable) {
            $markdown = false;
        }

        if ($markdown === false) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Privacy notice is missing.');
        }

        return Ga4Tag::measurementId() === null ? trim($markdown) : trim($markdown) . "\n\n" . self::GA4_SECTION;
    }
}
