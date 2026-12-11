<?php

declare(strict_types=1);

namespace CarrierLookup\Result;

/**
 * All observations for one logical field, with primary pick + conflicts.
 */
final class FieldAggregate implements \JsonSerializable
{
    /** @var list<FieldValue> */
    private array $observations = [];

    public function add(FieldValue $observation): void
    {
        // Deduplicate identical value+source pairs.
        foreach ($this->observations as $existing) {
            if ($existing->source === $observation->source && $existing->equals($observation->value)) {
                return;
            }
        }
        $this->observations[] = $observation;
    }

    /** @return list<FieldValue> */
    public function observations(): array
    {
        return $this->observations;
    }

    public function primary(): ?FieldValue
    {
        return $this->observations[0] ?? null;
    }

    /**
     * Observations whose normalized value differs from the primary.
     *
     * @return list<FieldValue>
     */
    public function conflicts(): array
    {
        $primary = $this->primary();
        if ($primary === null) {
            return [];
        }

        $out = [];
        foreach ($this->observations as $obs) {
            if (!$obs->equals($primary->value)) {
                $out[] = $obs;
            }
        }

        return $out;
    }

    public function hasConflicts(): bool
    {
        return $this->conflicts() !== [];
    }

    public function jsonSerialize(): array
    {
        $primary = $this->primary();
        $conflicts = array_map(
            static fn (FieldValue $f): array => $f->jsonSerialize(),
            $this->conflicts()
        );

        return [
            'value' => $primary?->value,
            'source' => $primary?->source,
            'observed_at' => $primary?->observedAt,
            'all_sources' => array_map(
                static fn (FieldValue $f): array => $f->jsonSerialize(),
                $this->observations
            ),
            'conflicts' => $conflicts,
            'has_conflicts' => $conflicts !== [],
        ];
    }
}
