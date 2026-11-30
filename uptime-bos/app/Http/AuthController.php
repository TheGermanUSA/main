<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Rbac;
use App\Core\Totp;
use App\Domain\ValidationException;

final class AuthController extends Controller
{
    /** @param array<string, mixed> $params */
    public function showLogin(array $params = []): void
    {
        if (Auth::check()) {
            redirect(Rbac::homePath());
        }
        $this->render('auth/login', ['title' => 'Sign in'], 'auth_layout');
    }

    /** @param array<string, mixed> $params */
    public function login(array $params = []): void
    {
        $email = strtolower(post_string('email'));
        $password = (string) ($_POST['password'] ?? '');
        $result = Auth::attempt($email, $password);
        if ($result === 'mfa') {
            redirect('/mfa');
        }
        if ($result === 'ok') {
            redirect(Rbac::homePath());
        }
        Flash::set('danger', 'Email or password is incorrect.');
        redirect('/login');
    }

    /** @param array<string, mixed> $params */
    public function logout(array $params = []): void
    {
        Auth::logout();
        redirect('/login');
    }

    /** @param array<string, mixed> $params */
    public function showMfa(array $params = []): void
    {
        if (Auth::check()) {
            redirect(Rbac::homePath());
        }
        if (empty($_SESSION['mfa_user_id'])) {
            redirect('/login');
        }
        $this->render('auth/mfa', ['title' => 'Verification code'], 'auth_layout');
    }

    /** @param array<string, mixed> $params */
    public function verifyMfa(array $params = []): void
    {
        $userId = (int) ($_SESSION['mfa_user_id'] ?? 0);
        if ($userId === 0) {
            redirect('/login');
        }
        $attempts = (int) ($_SESSION['mfa_attempts'] ?? 0);
        if ($attempts >= 5) {
            unset($_SESSION['mfa_user_id'], $_SESSION['mfa_attempts']);
            Flash::set('danger', 'Too many verification attempts. Sign in again.');
            redirect('/login');
        }
        $mfa = Database::one('SELECT secret FROM user_mfa WHERE user_id = ? AND enabled = 1', [$userId]);
        $code = post_string('code');
        $valid = $mfa !== null && Totp::verify((string) $mfa['secret'], $code);
        if (!$valid) {
            $valid = $this->consumeRecoveryCode($userId, $code);
        }
        if (!$valid) {
            $_SESSION['mfa_attempts'] = $attempts + 1;
            Flash::set('danger', 'That code is not valid.');
            redirect('/mfa');
        }
        Auth::completeMfa($userId);
        Audit::log('auth.mfa', 'user', $userId, 'MFA verification succeeded');
        redirect(Rbac::homePath());
    }

    /** @param array<string, mixed> $params */
    public function security(array $params = []): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $mfa = Database::one('SELECT enabled, confirmed_at, secret FROM user_mfa WHERE user_id = ?', [$userId]);
        $reveal = $_SESSION['mfa_recovery_plaintext'] ?? null;
        unset($_SESSION['mfa_recovery_plaintext']);
        $this->render('auth/security', [
            'title' => 'Security',
            'mfa' => $mfa,
            'recoveryCodes' => is_array($reveal) ? $reveal : null,
            'provisioning' => ($mfa && (int) $mfa['enabled'] === 0)
                ? Totp::provisioningUri((string) $mfa['secret'], (string) Auth::user()['email'])
                : null,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function enroll(array $params = []): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $action = post_string('mfa_action');
        try {
            if ($action === 'start') {
                $secret = Totp::generateSecret();
                Database::exec(
                    'INSERT INTO user_mfa (user_id, secret, enabled, confirmed_at)
                     VALUES (?, ?, 0, NULL)
                     ON DUPLICATE KEY UPDATE secret = VALUES(secret), enabled = 0, confirmed_at = NULL',
                    [$userId, $secret]
                );
                Database::exec('DELETE FROM user_mfa_recovery_codes WHERE user_id = ?', [$userId]);
                Flash::set('success', 'Add the secret to an authenticator app, then enter a code to turn MFA on.');
            } elseif ($action === 'confirm') {
                $mfa = Database::one('SELECT secret FROM user_mfa WHERE user_id = ?', [$userId]);
                if ($mfa === null || !Totp::verify((string) $mfa['secret'], post_string('code'))) {
                    throw new ValidationException('The code did not match. Check the secret and try again.');
                }
                Database::exec('UPDATE user_mfa SET enabled = 1, confirmed_at = NOW() WHERE user_id = ?', [$userId]);
                $codes = [];
                Database::exec('DELETE FROM user_mfa_recovery_codes WHERE user_id = ?', [$userId]);
                for ($i = 0; $i < 8; $i++) {
                    $plain = strtoupper(bin2hex(random_bytes(4)));
                    $codes[] = $plain;
                    Database::insert(
                        'INSERT INTO user_mfa_recovery_codes (user_id, code_hash) VALUES (?, ?)',
                        [$userId, password_hash($plain, PASSWORD_DEFAULT)]
                    );
                }
                $_SESSION['mfa_recovery_plaintext'] = $codes;
                Audit::log('auth.mfa_enable', 'user', $userId, 'MFA enabled');
                Flash::set('success', 'MFA is on for your account. Store the recovery codes shown below.');
            } elseif ($action === 'disable') {
                $user = Auth::user();
                if (!password_verify((string) ($_POST['password'] ?? ''), (string) $user['password_hash'])) {
                    throw new ValidationException('Current password is required to turn MFA off.');
                }
                Database::exec('DELETE FROM user_mfa_recovery_codes WHERE user_id = ?', [$userId]);
                Database::exec('DELETE FROM user_mfa WHERE user_id = ?', [$userId]);
                Audit::log('auth.mfa_disable', 'user', $userId, 'MFA disabled');
                Flash::set('success', 'MFA is off. Sign-in is password only until you enroll again.');
            } elseif ($action === 'password') {
                $user = Auth::user();
                $next = (string) ($_POST['new_password'] ?? '');
                if (!password_verify((string) ($_POST['current_password'] ?? ''), (string) $user['password_hash'])) {
                    throw new ValidationException('Current password is incorrect.');
                }
                if (strlen($next) < 12) {
                    throw new ValidationException('Use at least 12 characters.');
                }
                Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($next, PASSWORD_DEFAULT), $userId]);
                Audit::log('auth.password', 'user', $userId, 'Password changed');
                Flash::set('success', 'Password updated.');
            } else {
                throw new ValidationException('Unknown security action.');
            }
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/account/security');
    }

    private function consumeRecoveryCode(int $userId, string $code): bool
    {
        $code = strtoupper(preg_replace('/\s+/', '', $code) ?? '');
        if ($code === '') {
            return false;
        }
        $rows = Database::all(
            'SELECT id, code_hash FROM user_mfa_recovery_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
        foreach ($rows as $row) {
            if (password_verify($code, (string) $row['code_hash'])) {
                Database::exec('UPDATE user_mfa_recovery_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
                return true;
            }
        }
        return false;
    }
}
