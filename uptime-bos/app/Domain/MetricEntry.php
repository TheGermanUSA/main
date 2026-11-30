<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Http;

final class MetricEntry
{
    /** @param array<string, mixed> $user @param list<string> $categories */
    public static function submit(array $user, string $code, array $categories): array
    {
        $kpi = KpiService::findByCode($code);
        if ($kpi === null || !in_array($kpi['category'], $categories, true) || !KpiService::canEnter($user, $kpi)) {
            Http::abort(403, 'You cannot enter that KPI.');
        }
        $start = post_date('period_start');
        $end = post_date('period_end');
        $actual = post_float('actual');
        if ($start === null || $end === null || $actual === null) {
            throw new ValidationException('Period start, period end, and a numeric actual are required.');
        }
        return KpiService::record(
            (int) $kpi['id'],
            $start,
            $end,
            $actual,
            post_string('notes') !== '' ? post_string('notes') : null,
            post_string('corrective_action') !== '' ? post_string('corrective_action') : null,
            'manual',
            null,
            (int) $user['id']
        );
    }
}
