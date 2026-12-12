<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Legal;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Throwable;

final class RefundController extends Controller
{
    public const TITLE = 'Refund and Cancellation Policy';

    public const DESCRIPTION = 'How to cancel a PropertyTrail plan, and when we refund what you paid.';

    public function __invoke(): Response
    {
        try {
            $markdown = file_get_contents(base_path(Legal::REFUNDS_FILE));
        } catch (Throwable) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Refund and cancellation policy is missing.');
        }

        if ($markdown === false) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Refund and cancellation policy is missing.');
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
