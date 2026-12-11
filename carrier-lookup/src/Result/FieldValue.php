<?php

declare(strict_types=1);

namespace CarrierLookup\Result;

/**
 * A single observation of a field from one provider.
 */
final class FieldValue implements \JsonSerializable
{
    public function __construct(
        public readonly mixed $value,
        public readonly string $source,
        public readonly ?string $observedAt = null,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'value' => $this->value,
            'source' => $this->source,
            'observed_at' => $this->observedAt,
        ];
    }

    public function equals(mixed $other): bool
    {
        return self::normalizeComparable($this->value) === self::normalizeComparable($other);
    }

    public static function normalizeComparable(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            $copy = $value;
            array_walk_recursive($copy, static function (&$v): void {
                if (is_string($v)) {
                    $v = mb_strtolower(trim($v));
                }
            });
            ksort($copy);

            return json_encode($copy) ?: '';
        }
        if (is_numeric($value) && !is_string($value)) {
            return (string) $value;
        }

        return mb_strtolower(trim((string) $value));
    }
}
