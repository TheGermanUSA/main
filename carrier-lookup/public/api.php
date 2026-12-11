<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use CarrierLookup\Bootstrap;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$basePath = dirname(__DIR__);
Bootstrap::boot($basePath);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use GET or POST.']);
    exit;
}

$input = '';
if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        $input = is_array($json) ? (string) ($json['number'] ?? $json['phone'] ?? '') : '';
    } else {
        $input = (string) ($_POST['number'] ?? $_POST['phone'] ?? '');
    }
} else {
    $input = (string) ($_GET['number'] ?? $_GET['phone'] ?? '');
}

$input = trim($input);
if ($input === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required parameter: number']);
    exit;
}

if (strlen($input) > 40) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Phone number input is too long.']);
    exit;
}

$limiter = Bootstrap::createRateLimiter($basePath);
$clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'cli';
if (is_string($clientIp) && str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}
$rate = $limiter->attempt('api:' . $clientIp);
header('X-RateLimit-Remaining: ' . $rate['remaining']);

if (!$rate['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . $rate['retry_after']);
    echo json_encode([
        'ok' => false,
        'error' => 'Rate limit exceeded. Try again shortly.',
        'retry_after' => $rate['retry_after'],
    ]);
    exit;
}

$bypassCache = isset($_GET['nocache']) || isset($_POST['nocache']);
$service = Bootstrap::createLookupService($basePath);
$result = $service->lookup($input, $bypassCache);

if ($result->getError() !== null) {
    http_response_code(422);
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
