<?php

namespace App\Ads\Attribution;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Counts visits per day / source / medium / campaign / landing page in ad_daily_stats with one upsert
 * (insert the bucket or add 1 to it). Counting never breaks a page: errors are reported and ignored.
 */
final class VisitCounter
{
    public function hit(Touch $touch, int $landingPageId = 0): void
    {
        try {
            DB::table('ad_daily_stats')->upsert(
                [[
                    'date' => now()->toDateString(),
                    'source' => mb_substr($touch->reportSource(), 0, 100),
                    'medium' => mb_substr($touch->reportMedium(), 0, 100),
                    'campaign' => (string) $touch->campaign,
                    'landing_page_id' => $landingPageId,
                    'visits' => 1,
                ]],
                ['date', 'source', 'medium', 'campaign', 'landing_page_id'],
                ['visits' => DB::raw('ad_daily_stats.visits + 1')],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
