<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Http\Controllers\Api\Concerns\AnswersCaptureRequests;
use App\Http\Controllers\Controller;
use App\Models\CaptureLink;
use App\Models\CaptureSignOff;
use App\Services\CaptureLinkService;
use App\Services\CaptureSignOffCopy;
use App\Services\CaptureSignOffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The tenant's signed copy on WhatsApp, on the number the capture link went to. */
final class PublicCaptureSignOffShareController extends Controller
{
    use AnswersCaptureRequests;

    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly CaptureSignOffService $signOffs,
        private readonly CaptureSignOffCopy $copies,
    ) {}

    /** WhatsApps the tenant a private, expiring link to their copy. */
    public function whatsApp(Request $request, WhatsAppAdapterInterface $whatsApp): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $latest = $this->signOffs->latest($link->lease_id, $link->phase);

        if ($latest === null) {
            return response()->json(['message' => 'Nothing has been signed yet.'], Response::HTTP_NOT_FOUND);
        }

        if (!$link->canWhatsApp()) {
            return $this->refuse('We have no WhatsApp number for you. Email the copy instead.');
        }

        $url = URL::temporarySignedRoute('capture.sign-off.shared-copy', now()->addDays(7), ['signOff' => $latest->id]);

        try {
            $whatsApp->sendMessage(
                'signoff-copy-wa-' . $latest->id . '-' . sha1((string) $link->sent_phone),
                (string) $link->sent_phone,
                'Your signed record '
                . $latest->reference()
                . ' is ready. Open it here (private link, 7 days): '
                . $url,
            );
        } catch (Throwable $exception) {
            report($exception);

            return $this->refuse('We could not send the WhatsApp message. Try email instead.');
        }

        return $this->private(['data' => ['sent' => true]]);
    }

    /** The expiring link WhatsApp carries. The signature is the authority, so it needs no capture token. */
    public function sharedCopy(int $signOff): Response
    {
        $model = CaptureSignOff::query()->allOrganisations()->find($signOff);

        if ($model === null) {
            return response()->json(['message' => 'Not found.'], Response::HTTP_NOT_FOUND);
        }

        return $this->copies->download($model);
    }
}
