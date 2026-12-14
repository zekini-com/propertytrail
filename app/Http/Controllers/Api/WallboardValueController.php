<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentOrganisation;
use App\Support\Wallboard\WallboardCounts;
use App\Support\Wallboard\WallboardViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;
use Zekini\Wallboard\Contracts\MeasureRegistry;
use Zekini\Wallboard\Contracts\ViewerResolver;
use Zekini\Wallboard\Repositories\DashboardRepository;
use Zekini\Wallboard\Support\Measure;
use Zekini\Wallboard\Support\SharedDashboardBuilder;

/**
 * The figures a dashboard screen loads once, before it follows the pushes: the wallboard package draws the panes
 * and never reads product data itself.
 */
final class WallboardValueController extends Controller
{
    public function __construct(
        private readonly WallboardCounts $counts,
        private readonly MeasureRegistry $registry,
    ) {}

    /**
     * The current organisation's value of every measure the signed-in viewer's rights allow.
     */
    public function index(ViewerResolver $viewer, CurrentOrganisation $currentOrganisation): JsonResponse
    {
        $held = $viewer->rights();

        $allowed = array_values(array_filter(
            $this->registry->all(),
            static fn(Measure $measure): bool => array_diff($measure->rights, $held) === [],
        ));

        $answer = $this->answer($allowed, $currentOrganisation->id());
        // What the screen offers; the package's own routes still decide what is allowed.
        $answer['meta']['can_view'] = in_array(WallboardViewer::VIEW, $held, true);
        $answer['meta']['can_edit'] = in_array(WallboardViewer::EDIT, $held, true);

        return response()->json($answer);
    }

    /**
     * The same for a share link's kiosk, which is not signed in: only the measures on that one dashboard, and only
     * while the link is live and its passcode, when it has one, is right. The token arrives in a header, never the URL.
     */
    public function shared(
        Request $request,
        DashboardRepository $dashboards,
        SharedDashboardBuilder $builder,
    ): JsonResponse {
        $token = $request->header('X-Share-Token');
        $dashboard = is_string($token) && $token !== '' ? $dashboards->findByShareToken($token) : null;

        if ($dashboard === null || !ctype_digit((string) $dashboard->client_id)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $passcode = $request->header('X-Share-Passcode');

        if (
            $dashboard->share_passcode_hash !== null
            && !Hash::check(is_string($passcode) ? $passcode : '', $dashboard->share_passcode_hash)
        ) {
            abort(Response::HTTP_PRECONDITION_REQUIRED, 'This link needs a passcode.');
        }

        $measures = [];

        // The builder has already left out every pane the dashboard owner's rights do not allow.
        foreach ($builder->build($dashboard)['entries'] as $entry) {
            /** @var string|null $key */
            $key = $entry['settings']['data']['measure'] ?? null;
            $measure = is_string($key) ? $this->registry->find($key) : null;

            if ($measure !== null) {
                $measures[$measure->key] = $measure;
            }
        }

        return response()
            ->json($this->answer(array_values($measures), (int) $dashboard->client_id))
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Vary' => 'X-Share-Token, X-Share-Passcode']);
    }

    /**
     * Each measure's value, and what to call it: a share link's kiosk cannot read the registry.
     *
     * @param list<Measure> $measures
     * @return array{data: object, meta: array<string, mixed>}
     */
    private function answer(array $measures, ?int $organisationId): array
    {
        $keys = array_map(static fn(Measure $measure): string => $measure->key, $measures);
        $named = [];

        foreach ($measures as $measure) {
            $named[$measure->key] = ['label' => $measure->label, 'unit' => $measure->unit];
        }

        return [
            'data' => (object) ($organisationId === null ? [] : $this->counts->values($keys, $organisationId)),
            'meta' => ['measures' => (object) $named],
        ];
    }
}
