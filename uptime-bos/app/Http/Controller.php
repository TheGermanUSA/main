<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\View;

class Controller
{
    protected function render(string $view, array $data = [], ?string $layout = 'layout'): void
    {
        View::render($view, $data, $layout);
    }
}
