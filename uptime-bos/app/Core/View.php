<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layout'): void
    {
        $user = $data['currentUser'] ?? Auth::user();
        $data['currentUser'] = $user;
        $data['flash'] = array_key_exists('flash', $data) ? $data['flash'] : Flash::pull();
        $data['title'] = $data['title'] ?? 'Uptime USA';
        $data['nav'] = Rbac::navigation();
        $data['adminNav'] = Rbac::adminNavigation();
        $data['sampleMode'] = sample_mode();
        $data['unread'] = notifications_for($user);
        $viewFile = self::path($template);
        extract($data, EXTR_SKIP);
        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();
        if ($layout === null || $layout === '') {
            echo $content;
            return;
        }
        require self::path($layout);
    }

    public static function partial(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require self::path($template);
    }

    private static function path(string $template): string
    {
        $file = Config::get('root') . '/app/Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Missing view ' . $template);
        }
        return $file;
    }
}
