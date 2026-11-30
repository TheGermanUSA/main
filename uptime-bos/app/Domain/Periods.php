<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final class Periods
{
    /** @return array{0:string,1:string} */
    public static function current(string $frequency, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        if ($frequency === 'weekly') {
            $monday = $today->modify('monday this week');
            return [$monday->format('Y-m-d'), $monday->modify('+6 days')->format('Y-m-d')];
        }
        if ($frequency === 'quarterly') {
            $month = (int) $today->format('n');
            $startMonth = ((int) ceil($month / 3) - 1) * 3 + 1;
            $start = $today->setDate((int) $today->format('Y'), $startMonth, 1);
            $end = $start->modify('+3 months')->modify('-1 day');
            return [$start->format('Y-m-d'), $end->format('Y-m-d')];
        }
        return [
            $today->modify('first day of this month')->format('Y-m-d'),
            $today->modify('last day of this month')->format('Y-m-d'),
        ];
    }

    /** @return array{0:string,1:string} */
    public static function previous(string $frequency, string $periodStart): array
    {
        $start = new DateTimeImmutable($periodStart);
        if ($frequency === 'weekly') {
            $previous = $start->modify('-7 days');
            return [$previous->format('Y-m-d'), $previous->modify('+6 days')->format('Y-m-d')];
        }
        if ($frequency === 'quarterly') {
            return [$start->modify('-3 months')->format('Y-m-d'), $start->modify('-1 day')->format('Y-m-d')];
        }
        return [
            $start->modify('first day of last month')->format('Y-m-d'),
            $start->modify('-1 day')->format('Y-m-d'),
        ];
    }

    public static function label(string $start, string $end): string
    {
        $from = new DateTimeImmutable($start);
        $to = new DateTimeImmutable($end);
        if ($from->format('Y-m') === $to->format('Y-m') && $from->format('d') === '01') {
            return $from->format('M Y');
        }
        return $from->format('M j') . ' – ' . $to->format('M j, Y');
    }
}
