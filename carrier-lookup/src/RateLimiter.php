<?php

declare(strict_types=1);

namespace CarrierLookup;

/**
 * Fixed-window file-based rate limiter.
 */
final class RateLimiter
{
    public function __construct(
        private readonly string $directory,
        private readonly int $maxRequests = 60,
        private readonly int $windowSeconds = 60,
    ) {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public function attempt(string $identifier): array
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $identifier) ?: 'anonymous';
        $path = $this->directory . '/' . $safe . '.json';
        $now = time();
        $windowStart = $now - ($now % $this->windowSeconds);

        $state = ['window_start' => $windowStart, 'count' => 0];
        if (is_file($path)) {
            $raw = file_get_contents($path);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && isset($decoded['window_start'], $decoded['count'])) {
                $state = $decoded;
            }
        }

        if ((int) $state['window_start'] !== $windowStart) {
            $state = ['window_start' => $windowStart, 'count' => 0];
        }

        if ((int) $state['count'] >= $this->maxRequests) {
            $retryAfter = $windowStart + $this->windowSeconds - $now;

            return [
                'allowed' => false,
                'remaining' => 0,
                'retry_after' => max(1, $retryAfter),
            ];
        }

        $state['count'] = (int) $state['count'] + 1;
        file_put_contents($path, json_encode($state), LOCK_EX);

        return [
            'allowed' => true,
            'remaining' => max(0, $this->maxRequests - (int) $state['count']),
            'retry_after' => 0,
        ];
    }
}
