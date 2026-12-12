<?php

declare(strict_types=1);

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\PublicPage;
use Illuminate\Http\Response;

/**
 * Short how-tos for tenants and staff. The content is the product's own; the fleet's Fleet Help
 * indexes it, so there is no separate help system here.
 */
final class HelpController extends Controller
{
    public const TITLE = 'Help for tenants and property staff';

    public const DESCRIPTION = 'Short how-tos for taking property photos and for managing properties.';

    /** @var array<string, array{audience: string, title: string, description: string, steps: list<string>}> */
    public const ARTICLES = [
        'open-your-link' => [
            'audience' => 'tenant',
            'title' => 'Open your photo link',
            'description' => 'The link works in your phone browser. No account or app is needed.',
            'steps' => [
                'Tap the link you were sent. It opens in your phone browser.',
                'Tap Start. If you have been here before, tap Continue and you pick up where you stopped.',
                'Keep the link. It works until the date shown on the first screen.',
                'If the link says it has expired, ask the property staff for a new one.',
            ],
        ],
        'allow-camera-and-notifications' => [
            'audience' => 'tenant',
            'title' => 'Allow the camera and notifications',
            'description' => 'The camera takes the photos. Notifications remind you until every room is done.',
            'steps' => [
                'When the phone asks to use the camera, tap Allow. Without it no photos can be taken.',
                'On the notifications screen, tap Turn on notifications, allow them, then come back and tap I have turned them on.',
                'Said no by mistake? Open your browser settings, find this site and switch the camera or notifications back on.',
                'Cannot turn notifications on? Tap I can\'t turn them on and enter a WhatsApp number. Reminders go there instead.',
            ],
        ],
        'add-to-iphone-home-screen' => [
            'audience' => 'tenant',
            'title' => 'Add the page to your iPhone Home Screen',
            'description' => 'An iPhone only allows notifications once the page is on the Home Screen.',
            'steps' => [
                'Open the link in Safari.',
                'Tap the Share button, the square with an arrow.',
                'Scroll down and tap Add to Home Screen, then tap Add.',
                'Open the page from the new icon on your Home Screen and turn on notifications there.',
            ],
        ],
        'take-photos-room-by-room' => [
            'audience' => 'tenant',
            'title' => 'Take photos room by room',
            'description' => 'One question and one button on each screen. Inside and outside, every room.',
            'steps' => [
                'Take a quick selfie first. It shows who took the photos, and only the property staff can see it.',
                'Type the room name or tap a suggestion such as Kitchen. Tick This is outside for a garden or a yard.',
                'Stand in corner 1 and photograph the opposite corner. Then go to the next corner and repeat.',
                'Cannot stand in a corner? Tap I can\'t stand there and photograph from the doorway or the nearest spot.',
                'Tap No more corners when the room is covered, then rate the room from Excellent to Damaged.',
                'Go to the very next room and repeat until every room and outside area is done.',
            ],
        ],
        'report-broken-damaged-or-missing' => [
            'audience' => 'tenant',
            'title' => 'Report something broken, damaged or missing',
            'description' => 'Tell us about each problem and photograph it.',
            'steps' => [
                'After rating a room, answer Yes to Is anything broken, damaged or missing.',
                'Choose Broken, Damaged or Missing, then describe it in a few words.',
                'Take a close-up of the problem. For something missing, photograph where it should be, or tap Skip.',
                'Another problem in the same room? Tap Yes, another. Otherwise tap No, that is all.',
                'Found one later? On the last screens tap Report a problem and choose the room.',
            ],
        ],
        'stop-and-continue' => [
            'audience' => 'tenant',
            'title' => 'Stop and continue later',
            'description' => 'Your photos are saved on your phone first, so nothing is lost.',
            'steps' => [
                'Tap Stop at the top of any screen whenever you need a break.',
                'Open the same link on the same phone and tap Continue.',
                'No signal? Keep going. Photos upload when the phone is back online. A line at the bottom says how many are waiting.',
                'Keep the page open until it says Your photos have uploaded.',
            ],
        ],
        'selfie-and-phone-unlock' => [
            'audience' => 'tenant',
            'title' => 'The selfie and the phone unlock',
            'description' => 'Both are there so that only you can add photos with your link.',
            'steps' => [
                'The selfie shows who took the photos. Only the property staff can see it.',
                'Lock this link to your phone offers a face, fingerprint or PIN unlock. The face or fingerprint stays on the phone and is never sent to us.',
                'Tap Not now if you would rather not. You can still take the photos.',
                'Locked out on a new phone? Ask the property staff to reset the phone unlock.',
            ],
        ],
        'set-up-a-property' => [
            'audience' => 'staff',
            'title' => 'Set up a property',
            'description' => 'Add the property, its rooms and the lease before sending a link.',
            'steps' => [
                'Open Property setup and choose New property. Pick a site if you use sites, then tap Create property.',
                'Add the rooms with Add room. Tenants can add more rooms when they capture.',
                'Choose Add lease and enter the tenant and the lease dates.',
            ],
        ],
        'send-a-capture-link' => [
            'audience' => 'staff',
            'title' => 'Send a tenant a photo link',
            'description' => 'One link for moving in, during the lease or moving out.',
            'steps' => [
                'Open the lease and find Tenant capture link.',
                'Choose Moving in, During the lease or Moving out.',
                'Tap Create link to copy it, or Create and send to send it to the tenant.',
                'Tap Withdraw to switch a link off if it went to the wrong person.',
                'A tenant locked out on a new phone needs a reset of the phone unlock from the lease.',
            ],
        ],
        'review-and-rename-rooms' => [
            'audience' => 'staff',
            'title' => 'Review and rename rooms',
            'description' => 'Tidy what the tenant captured so the report reads well.',
            'steps' => [
                'Open Lease photos and look through each room.',
                'Rename a room with its New room name box.',
                'Two rooms that are really one? Use Merge into to combine them.',
                'Check the tenant selfie and notes, and any broken, damaged or missing reports, before you sign off.',
            ],
        ],
        'move-out-and-new-tenant' => [
            'audience' => 'staff',
            'title' => 'Move a tenant out and start the next one',
            'description' => 'Keep the property history and hand the next tenant a clean start.',
            'steps' => [
                'Send the outgoing tenant a Moving out link and review the photos against the incoming record.',
                'Record the move-out on the lease. The history stays with the property.',
                'Add the next lease and send that tenant a Moving in link.',
                'Earlier photos can be shared with the new tenant. Personal information is left out.',
            ],
        ],
    ];

    private const AUDIENCES = [
        'tenant' => 'For tenants',
        'staff' => 'For property staff',
    ];

    public function __invoke(): Response
    {
        return response()
            ->view('marketing.help', [
                'title' => self::TITLE,
                'description' => self::DESCRIPTION,
                'audiences' => self::AUDIENCES,
                'articles' => self::ARTICLES,
            ])
            ->withHeaders(PublicPage::headers());
    }

    public function article(string $slug): Response
    {
        $article = self::ARTICLES[$slug] ?? null;

        if ($article === null) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return response()
            ->view('marketing.help-article', [
                'title' => $article['title'],
                'description' => $article['description'],
                'article' => $article,
            ])
            ->withHeaders(PublicPage::headers());
    }
}
