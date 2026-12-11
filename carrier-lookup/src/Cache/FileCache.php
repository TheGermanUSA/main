<?php

declare(strict_types=1);

namespace CarrierLookup\Cache;

/**
 * Simple filesystem JSON cache keyed by normalized phone number.
 */
final class FileCache
{
    public function __construct(
        private readonly string $directory,
        private readonly int $ttlSeconds = 86400,
    ) {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }
    }

    public function get(string $key): ?array
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['expires_at'], $payload['data'])) {
            return null;
        }

        if (time() > (int) $payload['expires_at']) {
            @unlink($path);

            return null;
        }

        return $payload['data'];
    }

    public function set(string $key, array $data): void
    {
        $payload = [
            'expires_at' => time() + $this->ttlSeconds,
            'cached_at' => gmdate('c'),
            'data' => $data,
        ];

        file_put_contents(
            $this->path($key),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function clear(): void
    {
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }
}
