<?php

declare(strict_types=1);

namespace App\Core;

final class Audit
{
    public static bool $enabled = true;

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    public static function log(
        string $action,
        string $entity,
        string|int|null $id,
        string $summary,
        ?array $before = null,
        ?array $after = null
    ): void {
        if (!self::$enabled) {
            return;
        }
        Database::exec(
            'INSERT INTO audit_log (user_id, action, entity_type, entity_id, summary, before_json, after_json, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                Auth::id(),
                $action,
                $entity,
                $id === null ? null : (string) $id,
                mb_substr($summary, 0, 255),
                $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
                $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );
    }
}
