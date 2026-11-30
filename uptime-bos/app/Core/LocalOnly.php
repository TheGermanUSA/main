<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Business data stays on this server.
 *
 * KPI history, meetings, imports, exports, and audit rows are the local MySQL
 * database and files under storage/. There is no cloud upload, object storage,
 * SaaS sync, telemetry, or outbound post of company data. CSV import and export
 * are local files. Vendor connectors must not call Autotask, Datto, Halo, a CRM,
 * accounting, or HR.
 *
 * enforceConfig() and enforceSource() run at startup. They refuse to boot if
 * .env turns on a remote store or if application code gains an HTTP client.
 * There is no switch to disable this.
 */
final class LocalOnly
{
    /** Env keys that would point company data or telemetry off this machine. */
    private const FORBIDDEN_ENV = [
        'AWS_ACCESS_KEY_ID',
        'AWS_SECRET_ACCESS_KEY',
        'AWS_SESSION_TOKEN',
        'AWS_BUCKET',
        'AWS_S3_BUCKET',
        'S3_BUCKET',
        'S3_ENDPOINT',
        'AZURE_STORAGE_CONNECTION_STRING',
        'AZURE_STORAGE_ACCOUNT',
        'AZURE_STORAGE_KEY',
        'GOOGLE_APPLICATION_CREDENTIALS',
        'GCS_BUCKET',
        'GOOGLE_CLOUD_STORAGE_BUCKET',
        'CLOUD_STORAGE',
        'OBJECT_STORAGE',
        'REMOTE_STORAGE',
        'SENTRY_DSN',
        'DATADOG_API_KEY',
        'DD_API_KEY',
        'TELEMETRY',
        'TELEMETRY_URL',
        'TELEMETRY_ENDPOINT',
        'ANALYTICS_URL',
        'SEGMENT_WRITE_KEY',
        'AMPLITUDE_API_KEY',
        'POSTHOG_API_KEY',
        'OTEL_EXPORTER_OTLP_ENDPOINT',
        'WEBHOOK_URL',
        'SAAS_SYNC',
    ];

    /** @param array<string, string> $vars Parsed .env values. */
    public static function enforceConfig(array $vars): void
    {
        if (array_key_exists('LOCAL_ONLY', $vars) && $vars['LOCAL_ONLY'] !== '1') {
            throw new RuntimeException('LOCAL_ONLY cannot be turned off. Business data stays on this server.');
        }
        $blocked = [];
        foreach (self::FORBIDDEN_ENV as $key) {
            if (isset($vars[$key]) && trim((string) $vars[$key]) !== '') {
                $blocked[] = $key;
            }
        }
        $driver = strtolower(trim((string) ($vars['STORAGE_DRIVER'] ?? '')));
        if ($driver !== '' && !in_array($driver, ['local', 'mysql', 'filesystem'], true)) {
            $blocked[] = 'STORAGE_DRIVER';
        }
        if ($blocked !== []) {
            throw new RuntimeException(
                'This application is local only. Remove from .env: ' . implode(', ', $blocked)
                . '. Do not add cloud storage, telemetry, or an outbound sync.'
            );
        }
    }

    /** Refuse to boot if app or bin PHP opens a remote connection. */
    public static function enforceSource(string $root): void
    {
        $roots = [$root . '/app', $root . '/bin'];
        foreach ($roots as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = $file->getPathname();
                if (str_ends_with($path, '/app/Core/LocalOnly.php')) {
                    continue;
                }
                $hit = self::remoteCall(self::stripComments((string) file_get_contents($path)));
                if ($hit !== null) {
                    $relative = substr($path, strlen($root) + 1);
                    throw new RuntimeException(
                        'Local-only guard: ' . $relative . ' uses ' . $hit
                        . '. Do not add HTTP clients, cloud storage, telemetry, or outbound posts of business data.'
                    );
                }
            }
        }
    }

    public static function vendorIdleMessage(string $label): string
    {
        return $label . ' does not call an external API. Measurements come in as a local CSV file. '
            . 'Any saved settings stay in MySQL on this server and are never sent.';
    }

    private static function stripComments(string $source): string
    {
        $stripped = preg_replace('!/\*.*?\*/!s', '', $source);
        if (!is_string($stripped)) {
            return $source;
        }
        $stripped = preg_replace('/^\s*(?:\/\/|#).*$/m', '', $stripped);
        return is_string($stripped) ? $stripped : $source;
    }

    private static function remoteCall(string $source): ?string
    {
        if (preg_match('/\b(curl_init|curl_exec|curl_setopt|curl_setopt_array|curl_multi_init|fsockopen|pfsockopen|stream_socket_client|stream_socket_server|SoapClient)\s*\(/', $source, $match) === 1) {
            return $match[1] . '()';
        }
        if (preg_match('/\b(?:file_get_contents|fopen|readfile)\s*\(\s*[\'"]https?:\/\//i', $source) === 1) {
            return 'a remote file read';
        }
        if (preg_match('/\bnew\s+\\\\?GuzzleHttp\\\\/', $source) === 1) {
            return 'a Guzzle HTTP client';
        }
        return null;
    }
}
