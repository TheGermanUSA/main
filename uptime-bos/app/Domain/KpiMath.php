<?php

declare(strict_types=1);

namespace App\Domain;

final class KpiMath
{
    public static function status(string $polarity, float $actual, float $target, float $greenRatio, float $yellowRatio): string
    {
        if (abs($target) < 0.0000001) {
            if ($polarity === 'lower_better') {
                return $actual <= 0 ? 'green' : 'red';
            }
            return $actual > 0 ? 'green' : ($actual == 0.0 ? 'yellow' : 'red');
        }
        $ratio = $actual / $target;
        if ($polarity === 'lower_better') {
            if ($ratio <= $greenRatio + 1e-9) {
                return 'green';
            }
            if ($ratio <= $yellowRatio + 1e-9) {
                return 'yellow';
            }
            return 'red';
        }
        if ($ratio + 1e-9 >= $greenRatio) {
            return 'green';
        }
        if ($ratio + 1e-9 >= $yellowRatio) {
            return 'yellow';
        }
        return 'red';
    }

    /** @return array{diff:float,pct:float|null} */
    public static function variance(float $actual, float $target): array
    {
        $diff = $actual - $target;
        $pct = abs($target) < 0.0000001 ? null : ($diff / $target) * 100;
        return ['diff' => $diff, 'pct' => $pct];
    }
}
