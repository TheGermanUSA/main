<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function verify(): void
    {
        $sent = (string) ($_POST['_csrf'] ?? '');
        $known = (string) ($_SESSION['_csrf'] ?? '');
        if ($known === '' || $sent === '' || !hash_equals($known, $sent)) {
            Http::abort(419, 'The form expired. Reload the page and try again.');
        }
    }
}
