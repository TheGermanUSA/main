<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Config
{
    /** @var array<string, mixed> */
    private static array $data = [];

    public static function load(string $root): void
    {
        $envPath = $root . '/.env';
        if (!is_file($envPath)) {
            throw new RuntimeException('Missing .env. Copy .env.example to .env and set the database credentials.');
        }
        $vars = self::parse($envPath);
        LocalOnly::enforceConfig($vars);
        $debug = ($vars['APP_DEBUG'] ?? '0') === '1';
        self::$data = [
            'root' => $root,
            'env' => $vars['APP_ENV'] ?? 'local',
            'debug' => $debug,
            'url' => rtrim($vars['APP_URL'] ?? 'http://127.0.0.1:8080', '/'),
            'base_path' => $vars['APP_BASE'] ?? '',
            'timezone' => $vars['APP_TIMEZONE'] ?? 'America/New_York',
            'session_name' => $vars['SESSION_NAME'] ?? 'uptime_bos_session',
            'db' => [
                'host' => $vars['DB_HOST'] ?? '127.0.0.1',
                'port' => $vars['DB_PORT'] ?? '3306',
                'socket' => $vars['DB_SOCKET'] ?? '',
                'name' => $vars['DB_NAME'] ?? 'uptime_bos',
                'user' => $vars['DB_USER'] ?? 'uptime_bos',
                'pass' => $vars['DB_PASS'] ?? '',
            ],
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$data[$key] ?? $default;
    }

    /** @return array{host:string,port:string,socket:string,name:string,user:string,pass:string} */
    public static function db(): array
    {
        /** @var array{host:string,port:string,socket:string,name:string,user:string,pass:string} $db */
        $db = self::$data['db'];
        return $db;
    }

    /** @return array<string, string> */
    private static function parse(string $path): array
    {
        $vars = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Could not read ' . $path);
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }
            $key = trim(substr($line, 0, $eq));
            $value = trim(substr($line, $eq + 1));
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }
            $vars[$key] = $value;
        }
        return $vars;
    }
}
