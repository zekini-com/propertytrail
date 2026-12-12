<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Legal;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class AboutController extends Controller
{
    public const TITLE = 'About PropertyTrail';

    public const DESCRIPTION = 'What PropertyTrail is, who it is for, who makes it and how to reach them.';

    public function __invoke(): Response
    {
        return response()
            ->view('marketing.legal', [
                'title' => self::TITLE,
                'description' => self::DESCRIPTION,
                'body' => Str::markdown((string) file_get_contents(base_path(Legal::ABOUT_FILE)), [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]),
            ])
            ->withHeaders(PublicPage::headers());
    }
}
