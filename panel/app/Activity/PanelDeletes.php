<?php

namespace App\Activity;

use App\Services\GarageS3;
use Illuminate\Support\Facades\DB;

/**
 * The delete calls the panel made to empty a bucket. Garage counts all the calls together: the
 * check on bursts of them (ActivityMonitor) takes these away.
 */
final class PanelDeletes
{
    public const string SCOPE = 'panel-deletes';

    /** Calls between two rows. */
    private const int EVERY = 50;

    private int $recorded;

    public function __construct(private readonly GarageS3 $garage)
    {
        $this->recorded = $garage->deleteCalls;
    }

    public function record(bool $all = false): void
    {
        $calls = $this->garage->deleteCalls - $this->recorded;
        if ($calls > 0 && ($all || $calls >= self::EVERY)) {
            DB::table('activity_samples')->insert(['scope' => self::SCOPE, 'deletes' => $calls, 'taken_at' => now()]);
            $this->recorded += $calls;
        }
    }
}
