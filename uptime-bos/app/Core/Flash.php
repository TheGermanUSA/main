<?php

declare(strict_types=1);

namespace App\Core;

final class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
    }

    /** @return array{type:string,message:string}|null */
    public static function pull(): ?array
    {
        $flash = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        if (!is_array($flash) || !isset($flash['type'], $flash['message'])) {
            return null;
        }
        return ['type' => (string) $flash['type'], 'message' => (string) $flash['message']];
    }
}
