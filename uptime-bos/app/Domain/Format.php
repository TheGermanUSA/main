<?php

declare(strict_types=1);

namespace App\Domain;

final class Format
{
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'green' => 'Good',
            'yellow' => 'Watch',
            'red' => 'Off track',
            default => ucfirst($status),
        };
    }

    public static function statusClass(string $status): string
    {
        return match ($status) {
            'green' => 'status-good',
            'yellow' => 'status-watch',
            'red' => 'status-off',
            default => 'status-neutral',
        };
    }

    public static function measure(?float $value, string $unit, bool $compact = false): string
    {
        if ($value === null) {
            return '—';
        }
        return match ($unit) {
            'dollars' => $compact ? self::compactMoney($value) : self::money($value),
            'percent' => number_format($value, 1) . '%',
            'days' => number_format($value, $value >= 10 ? 0 : 1) . ' days',
            'minutes' => number_format($value, $value >= 10 ? 0 : 1) . ' min',
            default => number_format($value, abs($value) >= 100 ? 0 : 1),
        };
    }

    public static function money(float $value): string
    {
        $sign = $value < 0 ? '-' : '';
        return $sign . '$' . number_format(abs($value), 0);
    }

    public static function compactMoney(float $value): string
    {
        $sign = $value < 0 ? '-' : '';
        $abs = abs($value);
        if ($abs >= 1000000) {
            return $sign . '$' . number_format($abs / 1000000, 1) . 'M';
        }
        if ($abs >= 1000) {
            $thousands = $abs / 1000;
            $decimals = abs($thousands - round($thousands)) < 0.05 ? 0 : 1;
            return $sign . '$' . number_format($thousands, $decimals) . 'K';
        }
        return $sign . '$' . number_format($abs, 0);
    }

    public static function signedPercent(float $value): string
    {
        $sign = $value > 0 ? '+' : '';
        return $sign . number_format($value, 1) . '%';
    }

    /** @param array<string, mixed> $kpi */
    public static function thresholdText(array $kpi): string
    {
        $green = number_format((float) $kpi['green_ratio'] * 100, 0);
        $yellow = number_format((float) $kpi['yellow_ratio'] * 100, 0);
        if ($kpi['polarity'] === 'lower_better') {
            return "Lower is better. Good at or below {$green}% of target. Watch at or below {$yellow}% of target. Otherwise Off track.";
        }
        return "Higher is better. Good at or above {$green}% of target. Watch at or above {$yellow}% of target. Otherwise Off track.";
    }

    public static function unitLabel(string $unit): string
    {
        return match ($unit) {
            'dollars' => 'Dollars',
            'percent' => 'Percent',
            'count' => 'Count',
            'days' => 'Days',
            'minutes' => 'Minutes',
            default => $unit,
        };
    }
}
