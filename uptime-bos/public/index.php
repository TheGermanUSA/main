<?php

declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$local = __DIR__ . $uriPath;
if ($uriPath !== '/' && $uriPath !== '/index.php' && is_file($local)) {
    return false;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Router;

Auth::start();

error_reporting(E_ALL);
ini_set('display_errors', '0');

set_exception_handler(static function (Throwable $e): void {
    $logDir = Config::get('root') . '/storage/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0775, true);
    }
    $line = sprintf(
        "[%s] %s in %s:%d\n%s\n",
        date('c'),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    );
    file_put_contents($logDir . '/app.log', $line, FILE_APPEND);
    if (!headers_sent()) {
        http_response_code(500);
    }
    $message = Config::get('debug') ? $e->getMessage() : 'Something went wrong. The error was logged.';
    try {
        \App\Core\View::render('errors/http', [
            'title' => 'Error',
            'code' => 500,
            'message' => $message,
        ], Auth::check() ? 'layout' : 'auth_layout');
    } catch (Throwable) {
        echo 'Internal error';
    }
});

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Content-Security-Policy: default-src \'self\'; img-src \'self\' data:; style-src \'self\'; script-src \'self\'; base-uri \'self\'; form-action \'self\'');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::verify();
}

$router = new Router();
require Config::get('root') . '/app/routes.php';
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
