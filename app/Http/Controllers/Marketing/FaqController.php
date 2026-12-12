<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class FaqController extends Controller
{
    public const TITLE = 'Frequently asked questions';

    public const DESCRIPTION = 'Answers about property condition reports, fair wear and tear, missed inspections and rental housing disputes.';

    public function __invoke(): Response
    {
        return response()
            ->view('marketing.faq', [
                'title' => self::TITLE,
                'description' => self::DESCRIPTION,
            ])
            ->withHeaders(PublicPage::headers());
    }
}
