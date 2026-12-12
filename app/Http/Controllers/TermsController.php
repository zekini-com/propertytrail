<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Legal;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Throwable;

final class TermsController extends Controller
{
    public const TITLE = 'Terms of Service';

    public const DESCRIPTION = 'The terms that govern your use of PropertyTrail.';

    public function __invoke(): Response
    {
        try {
            $markdown = file_get_contents(base_path(Legal::TERMS_FILE));
        } catch (Throwable) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terms document is missing.');
        }

        if ($markdown === false) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terms document is missing.');
        }

        return response()
            ->view('marketing.legal', [
                'title' => self::TITLE,
                'description' => self::DESCRIPTION,
                'body' => Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            ])
            ->withHeaders(PublicPage::headers());
    }
}
