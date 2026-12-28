<?php

declare(strict_types=1);

namespace App\Support;

final class CommunityMilestones
{
    /** A one-off, approved cumulative count of prior submissions. No legacy database in the web process. */
    public static function approved(): array
    {
        $raw = config('app.past_milestones');
        if (config('app.preview') || ! is_string($raw) || strlen($raw) > 160) {
            return [];
        }

        $series = [];
        $lastMonth = '';
        $lastCount = 0;
        foreach (explode(',', $raw) as $item) {
            if (! preg_match('/\A(20\d{2}-(?:03|06|09|12))=([1-9]\d{0,4}00)\z/', $item, $parts)) {
                return [];
            }
            [, $month, $floor] = $parts;
            if ($month <= $lastMonth || $month > now('Europe/Brussels')->format('Y-m') || (int) $floor - $lastCount < 100) {
                return [];
            }
            $lastMonth = $month;
            $lastCount = (int) $floor;
            $series[] = ['month' => $month, 'minimum' => $lastCount];
        }

        return count($series) >= 3 && count($series) <= 6 ? $series : [];
    }
}
