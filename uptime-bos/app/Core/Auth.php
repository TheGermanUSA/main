<?php

declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static bool $loaded = false;
    private static ?array $user = null;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name((string) Config::get('session_name'));
        $secure = str_starts_with((string) Config::get('url'), 'https://');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure,
        ]);
        session_start();
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id) && !is_string($id)) {
            return self::$user = null;
        }
        self::$user = self::findById((int) $id);
        if (self::$user === null || (int) self::$user['active'] !== 1) {
            self::$user = null;
            unset($_SESSION['user_id']);
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Flash::set('warning', 'Please sign in.');
            redirect('/login');
        }
    }

    public static function require(string $permission): void
    {
        self::requireLogin();
        if (!Rbac::can($permission)) {
            Http::abort(403, 'Your role does not include this area.');
        }
    }

    /** @return 'ok'|'mfa'|'fail' */
    public static function attempt(string $email, string $password): string
    {
        $fails = (int) ($_SESSION['login_fails'] ?? 0);
        if ($fails >= 8) {
            return 'fail';
        }
        $user = self::findByEmail($email);
        if ($user === null || (int) $user['active'] !== 1 || !password_verify($password, (string) $user['password_hash'])) {
            $_SESSION['login_fails'] = $fails + 1;
            return 'fail';
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $mfa = Database::one('SELECT user_id FROM user_mfa WHERE user_id = ? AND enabled = 1', [(int) $user['id']]);
        if ($mfa !== null) {
            session_regenerate_id(true);
            $_SESSION['mfa_user_id'] = (int) $user['id'];
            $_SESSION['mfa_attempts'] = 0;
            unset($_SESSION['login_fails']);
            return 'mfa';
        }
        self::establish($user);
        return 'ok';
    }

    public static function completeMfa(int $userId): void
    {
        $user = self::findById($userId);
        if ($user === null) {
            Http::abort(403, 'Sign-in could not be completed.');
        }
        unset($_SESSION['mfa_user_id'], $_SESSION['mfa_attempts']);
        self::establish($user);
    }

    /** @param array<string, mixed> $user */
    private static function establish(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        unset($_SESSION['login_fails']);
        self::$loaded = true;
        self::$user = $user;
        Database::exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [(int) $user['id']]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
        self::$loaded = false;
        self::$user = null;
    }

    public static function findById(int $id): ?array
    {
        return Database::one(self::selectSql() . ' WHERE u.id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::one(self::selectSql() . ' WHERE u.email = ?', [strtolower(trim($email))]);
    }

    private static function selectSql(): string
    {
        return 'SELECT u.*, r.code AS role_code, r.name AS role_name, r.is_read_only,
                       d.code AS department_code, d.name AS department_name
                FROM users u
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN departments d ON d.id = u.department_id';
    }
}
