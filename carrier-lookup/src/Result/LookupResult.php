<?php

declare(strict_types=1);

namespace CarrierLookup\Result;

/**
 * Aggregated phone lookup result with multi-source fields and conflict display.
 */
final class LookupResult implements \JsonSerializable
{
    /** @var array<string, FieldAggregate> */
    private array $fields = [];

    /** @var list<string> */
    private array $providersUsed = [];

    /** @var list<string> */
    private array $providersSkipped = [];

    private bool $fromCache = false;

    private ?string $error = null;

    /**
     * Record an observation. All sources are kept; first observation is primary.
     */
    public function add(string $key, mixed $value, string $source, ?string $observedAt = null): self
    {
        if ($value === null || $value === '') {
            return $this;
        }

        if (!isset($this->fields[$key])) {
            $this->fields[$key] = new FieldAggregate();
        }

        $this->fields[$key]->add(new FieldValue($value, $source, $observedAt ?? gmdate('c')));

        return $this;
    }

    /** @deprecated Use add() — kept for transitional call sites */
    public function set(string $key, mixed $value, string $source, ?string $cachedAt = null): self
    {
        return $this->add($key, $value, $source, $cachedAt);
    }

    /** @deprecated Use add() — all sources retained; no overwrite needed */
    public function overwrite(string $key, mixed $value, string $source, ?string $cachedAt = null): self
    {
        return $this->add($key, $value, $source, $cachedAt);
    }

    public function get(string $key): ?FieldAggregate
    {
        return $this->fields[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->fields[$key]);
    }

    /** @return array<string, FieldAggregate> */
    public function all(): array
    {
        return $this->fields;
    }

    public function markProviderUsed(string $name): self
    {
        if (!in_array($name, $this->providersUsed, true)) {
            $this->providersUsed[] = $name;
        }

        return $this;
    }

    public function markProviderSkipped(string $name, string $reason = 'credentials not configured'): self
    {
        $entry = $name . ' (' . $reason . ')';
        if (!in_array($entry, $this->providersSkipped, true)) {
            $this->providersSkipped[] = $entry;
        }

        return $this;
    }

    public function setFromCache(bool $fromCache): self
    {
        $this->fromCache = $fromCache;

        return $this;
    }

    public function setError(?string $error): self
    {
        $this->error = $error;

        return $this;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function isFromCache(): bool
    {
        return $this->fromCache;
    }

    /** @return list<string> */
    public function getProvidersUsed(): array
    {
        return $this->providersUsed;
    }

    /** @return list<string> */
    public function getProvidersSkipped(): array
    {
        return $this->providersSkipped;
    }

    /**
     * Fields that have conflicting values across sources.
     *
     * @return array<string, FieldAggregate>
     */
    public function conflictingFields(): array
    {
        $out = [];
        foreach ($this->fields as $key => $agg) {
            if ($agg->hasConflicts()) {
                $out[$key] = $agg;
            }
        }

        return $out;
    }

    public function merge(self $other): self
    {
        foreach ($other->all() as $key => $agg) {
            foreach ($agg->observations() as $obs) {
                $this->add($key, $obs->value, $obs->source, $obs->observedAt);
            }
        }
        foreach ($other->providersUsed as $p) {
            $this->markProviderUsed($p);
        }
        foreach ($other->providersSkipped as $p) {
            if (!in_array($p, $this->providersSkipped, true)) {
                $this->providersSkipped[] = $p;
            }
        }

        return $this;
    }

    public function jsonSerialize(): array
    {
        $fields = [];
        $conflicts = [];
        foreach ($this->fields as $key => $agg) {
            $fields[$key] = $agg->jsonSerialize();
            if ($agg->hasConflicts()) {
                $conflicts[$key] = $fields[$key]['conflicts'];
            }
        }

        return [
            'ok' => $this->error === null,
            'error' => $this->error,
            'from_cache' => $this->fromCache,
            'providers_used' => $this->providersUsed,
            'providers_skipped' => $this->providersSkipped,
            'fields' => $fields,
            'conflicts' => $conflicts,
            'has_conflicts' => $conflicts !== [],
        ];
    }

    public static function fromArray(array $data): self
    {
        $result = new self();
        $result->fromCache = (bool) ($data['from_cache'] ?? false);
        $result->error = $data['error'] ?? null;
        $result->providersUsed = $data['providers_used'] ?? [];
        $result->providersSkipped = $data['providers_skipped'] ?? [];

        foreach ($data['fields'] ?? [] as $key => $field) {
            $sources = $field['all_sources'] ?? null;
            if (is_array($sources) && $sources !== []) {
                foreach ($sources as $obs) {
                    $result->add(
                        $key,
                        $obs['value'] ?? null,
                        $obs['source'] ?? 'unknown',
                        $obs['observed_at'] ?? null
                    );
                }
            } else {
                $result->add(
                    $key,
                    $field['value'] ?? null,
                    $field['source'] ?? 'unknown',
                    $field['observed_at'] ?? $field['cached_at'] ?? null
                );
            }
        }

        return $result;
    }
}
