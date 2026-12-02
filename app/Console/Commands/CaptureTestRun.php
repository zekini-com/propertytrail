<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Lease;
use App\Services\CaptureLinkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A fresh tenant capture for testing: copies a test lease into a new one, so no
 * photo, selfie, answer or sign-off from an earlier run carries over, and prints
 * its link. Earlier copies are ended and their links withdrawn. Nothing is deleted.
 */
final class CaptureTestRun extends Command
{
    protected $signature = 'capture:test-run {lease : The test lease to copy} {--phase=incoming : incoming, interim or outgoing}';

    protected $description = 'Start a tenant capture from scratch on a copy of a test lease and print the new link.';

    public function handle(CaptureLinkService $links): int
    {
        $argument = $this->argument('lease');
        $option = $this->option('phase');
        $sourceId = is_numeric($argument) ? (int) $argument : 0;
        $phase = is_string($option) ? $option : '';

        if (!in_array($sourceId, config()->array('app.capture_test_leases'), true)) {
            $this->error('Lease ' . $sourceId . ' is not a test lease. Add it to CAPTURE_TEST_LEASES first.');

            return self::FAILURE;
        }

        if (!in_array($phase, ['incoming', 'interim', 'outgoing'], true)) {
            $this->error('The phase must be incoming, interim or outgoing.');

            return self::FAILURE;
        }

        $source = Lease::query()->withoutGlobalScopes()->findOrFail($sourceId);
        $prefix = $source->lease_reference . '-TEST-';

        $copy = $this->copy($source, $prefix, $links);

        $this->info($links->issue($copy, $phase, null)['url']);

        return self::SUCCESS;
    }

    /** Ends the earlier copies and makes a new one with the same rooms. */
    private function copy(Lease $source, string $prefix, CaptureLinkService $links): Lease
    {
        /** @var Lease */
        return DB::transaction(static function () use ($source, $prefix, $links): Lease {
            $earlier = Lease::query()
                ->withoutGlobalScopes()
                ->where('organisation_id', $source->organisation_id)
                ->where('lease_reference', 'like', $prefix . '%')
                ->where('status', '!=', Lease::STATUS_ENDED)
                ->get();

            foreach ($earlier as $old) {
                $links->revoke($old, null);
                $old->forceFill(['status' => Lease::STATUS_ENDED])->save();
            }

            $copy = $source->replicate(['previous_lease_id', 'moved_out_at', 'register_tenant_id']);
            $copy->forceFill(['lease_reference' => $prefix . now()->format('YmdHis'), 'status' => 'active'])->save();

            foreach (DB::table('lease_areas')->where('lease_id', $source->getKey())->get() as $area) {
                $row = (array) $area;
                unset($row['id']);
                $row['lease_id'] = $copy->getKey();
                DB::table('lease_areas')->insert($row);
            }

            return $copy;
        });
    }
}
