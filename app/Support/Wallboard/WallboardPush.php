<?php

declare(strict_types=1);

namespace App\Support\Wallboard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;
use Zekini\Wallboard\Models\Dashboard;
use Zekini\Wallboard\Push\MeasurePublisher;

/**
 * Pushes a measure to the dashboards that show it when a record behind it is saved or deleted, so no screen ever
 * refreshes on a timer (standards docs/websocket-broadcasting.md section 2.7). One push per measure and organisation
 * per transaction, sent after the commit; an organisation with no dashboard showing the measure is never counted.
 */
final class WallboardPush
{
    /** @var array<string, true> */
    private array $pending = [];

    public function __construct(
        private readonly WallboardCounts $counts,
        private readonly MeasurePublisher $publisher,
    ) {}

    public function moved(Model $model): void
    {
        /** @var int|string|null $organisationId */
        $organisationId = $model->getAttribute('organisation_id');

        if (!is_numeric($organisationId)) {
            return;
        }

        foreach (WallboardMeasures::MOVED_BY[$model::class] ?? [] as $measure) {
            $this->queue($measure, (int) $organisationId);
        }
    }

    private function queue(string $measure, int $organisationId): void
    {
        $key = $measure . '|' . $organisationId;

        if (array_key_exists($key, $this->pending)) {
            return;
        }

        $this->pending[$key] = true;

        DB::afterCommit(function () use ($key, $measure, $organisationId): void {
            unset($this->pending[$key]);
            $this->publish($measure, $organisationId);
        });
    }

    /**
     * A failed push is reported, never thrown: the save that caused it has already committed.
     */
    private function publish(string $measure, int $organisationId): void
    {
        /** @var array<string, int|null> $counted counted once, and only when a dashboard shows the measure */
        $counted = [];

        try {
            $this->publisher->publishEach(
                $measure,
                function (Dashboard $dashboard) use (&$counted, $measure, $organisationId): ?int {
                    if (!array_key_exists($measure, $counted)) {
                        $counted[$measure] = $this->counts->of($measure, $organisationId);
                    }

                    return $counted[$measure];
                },
                (string) $organisationId,
            );
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }
}
