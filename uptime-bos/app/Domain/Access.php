<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Database;
use App\Core\Rbac;

final class Access
{
    /** @param array<string, mixed> $user @return array{0:string,1:list<mixed>} */
    public static function issueScope(array $user): array
    {
        $role = (string) $user['role_code'];
        if (in_array($role, ['ceo', 'coo', 'admin'], true)) {
            return ['1=1', []];
        }
        if ($role === 'cfo') {
            return ['(i.department_id IS NULL OR i.department_id = ? OR i.owner_user_id = ?)', [(int) $user['department_id'], (int) $user['id']]];
        }
        if ($role === 'cro') {
            return [
                '(i.department_id IS NULL OR i.owner_user_id = ? OR i.department_id IN (SELECT id FROM departments WHERE code IN ("sales","marketing","customer_success")))',
                [(int) $user['id']],
            ];
        }
        if ($role === 'employee') {
            return ['i.owner_user_id = ?', [(int) $user['id']]];
        }
        return ['(i.department_id IS NULL OR i.department_id = ? OR i.owner_user_id = ?)', [(int) $user['department_id'], (int) $user['id']]];
    }

    /** @param array<string, mixed> $user @return array{0:string,1:list<mixed>} */
    public static function todoScope(array $user): array
    {
        $role = (string) $user['role_code'];
        if (in_array($role, ['ceo', 'coo', 'admin'], true)) {
            return ['1=1', []];
        }
        if ($role === 'employee') {
            return ['t.assignee_user_id = ?', [(int) $user['id']]];
        }
        if (in_array($role, ['cfo', 'cro', 'department_head', 'manager'], true)) {
            return ['(t.department_id IS NULL OR t.department_id = ? OR t.assignee_user_id = ?)', [(int) $user['department_id'], (int) $user['id']]];
        }
        return ['t.assignee_user_id = ?', [(int) $user['id']]];
    }

    /** @param array<string, mixed> $user @return array{0:string,1:list<mixed>} */
    public static function rockScope(array $user): array
    {
        $role = (string) $user['role_code'];
        if (in_array($role, ['ceo', 'coo', 'admin', 'board'], true)) {
            return ['1=1', []];
        }
        if ($role === 'cfo') {
            return ['(r.company_level = 1 OR r.department_id = ? OR r.owner_user_id = ?)', [(int) $user['department_id'], (int) $user['id']]];
        }
        if ($role === 'cro') {
            return [
                '(r.company_level = 1 OR r.owner_user_id = ? OR r.department_id IN (SELECT id FROM departments WHERE code IN ("sales","marketing","customer_success")))',
                [(int) $user['id']],
            ];
        }
        if ($role === 'employee') {
            return ['(r.owner_user_id = ? OR r.company_level = 1)', [(int) $user['id']]];
        }
        return ['(r.company_level = 1 OR r.department_id = ? OR r.owner_user_id = ?)', [(int) $user['department_id'], (int) $user['id']]];
    }

    /** @param array<string, mixed> $user */
    public static function canEditRock(array $user, array $rock): bool
    {
        if (!Rbac::can('rocks.edit', $user)) {
            return false;
        }
        if (in_array($user['role_code'], ['ceo', 'coo'], true)) {
            return true;
        }
        if ((int) $rock['owner_user_id'] === (int) $user['id']) {
            return true;
        }
        return $user['department_id'] !== null && (int) $rock['department_id'] === (int) $user['department_id'];
    }

    /** @return list<array<string, mixed>> */
    public static function users(): array
    {
        return Database::all(
            'SELECT u.id, u.name, u.email, u.title, r.name AS role_name, d.name AS department_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.active = 1
             ORDER BY u.name'
        );
    }

    /** @return list<array<string, mixed>> */
    public static function departments(): array
    {
        return Database::all('SELECT id, code, name FROM departments ORDER BY name');
    }
}
