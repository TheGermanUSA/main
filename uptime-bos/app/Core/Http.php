<?php

declare(strict_types=1);

namespace App\Core;

final class Http
{
    public static function abort(int $code, string $message = ''): never
    {
        http_response_code($code);
        $titles = [
            403 => 'Forbidden',
            404 => 'Not found',
            419 => 'Page expired',
            422 => 'Could not save',
        ];
        $title = $titles[$code] ?? 'Error';
        if ($message === '') {
            $message = $title;
        }
        $layout = Auth::check() ? 'layout' : 'auth_layout';
        View::render('errors/http', [
            'title' => $title,
            'code' => $code,
            'message' => $message,
        ], $layout);
        exit;
    }
}
