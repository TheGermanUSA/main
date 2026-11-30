<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path): string
{
    if ($path === '') {
        $path = '/';
    }
    if (!str_starts_with($path, '/')) {
        $path = '/' . $path;
    }
    $base = rtrim((string) Config::get('base_path', ''), '/');
    return $base . $path;
}

function asset(string $path): string
{
    $relative = ltrim($path, '/');
    $full = Config::get('root') . '/public/assets/' . $relative;
    $version = is_file($full) ? (string) filemtime($full) : '1';
    return url('/assets/' . $relative) . '?v=' . $version;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_field(): string
{
    return Csrf::field();
}

function post_string(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function post_float(string $key): ?float
{
    $value = str_replace([',', '$', ' '], '', post_string($key));
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    return (float) $value;
}

function post_int(string $key): ?int
{
    $value = post_string($key);
    if ($value === '' || !preg_match('/^-?\d+$/', $value)) {
        return null;
    }
    return (int) $value;
}

function post_date(string $key): ?string
{
    $value = post_string($key);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$dt || $dt->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

function safe_return(string $fallback): string
{
    $return = post_string('return_to');
    if ($return !== '' && str_starts_with($return, '/') && !str_starts_with($return, '//') && !str_contains($return, '://') && !str_contains($return, "\n")) {
        return $return;
    }
    return $fallback;
}

function json_script(mixed $data): string
{
    return json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
    );
}

function sample_mode(): bool
{
    static $value = null;
    if ($value !== null) {
        return $value;
    }
    try {
        $row = Database::one("SELECT svalue FROM settings WHERE skey = 'sample_data'");
        $value = $row !== null && $row['svalue'] === '1';
    } catch (Throwable) {
        $value = false;
    }
    return $value;
}

function notifications_for(?array $user): array
{
    if ($user === null) {
        return [];
    }
    try {
        return Database::all(
            'SELECT id, kind, message, link_path, created_at
             FROM notifications
             WHERE user_id = ? AND read_at IS NULL
             ORDER BY id DESC
             LIMIT 8',
            [(int) $user['id']]
        );
    } catch (Throwable) {
        return [];
    }
}

function nav_active(string $href): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim((string) Config::get('base_path', ''), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    if ($href === '/dashboard' && ($path === '/' || $path === '/dashboard')) {
        return 'active';
    }
    if ($href !== '/dashboard' && ($path === $href || str_starts_with($path, $href . '/'))) {
        return 'active';
    }
    return '';
}

function current_user(): ?array
{
    return Auth::user();
}

function status_pill(?string $status): string
{
    if ($status === null || $status === '') {
        return '<span class="status-pill status-neutral">No data</span>';
    }
    return '<span class="status-pill ' . e(\App\Domain\Format::statusClass($status)) . '">'
        . e(\App\Domain\Format::statusLabel($status)) . '</span>';
}

function measure_value(mixed $value, string $unit, bool $compact = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return e(\App\Domain\Format::measure((float) $value, $unit, $compact));
}

function money_value(mixed $value, bool $compact = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $number = (float) $value;
    return e($compact ? \App\Domain\Format::compactMoney($number) : \App\Domain\Format::money($number));
}
