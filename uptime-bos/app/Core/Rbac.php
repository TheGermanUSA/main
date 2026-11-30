<?php

declare(strict_types=1);

namespace App\Core;

final class Rbac
{
    /** @var array<int, array{0:string,1:string,2:string}> */
    public const MODULES = [
        ['dashboard.view', '/dashboard', 'Executive Dashboard'],
        ['kpi.view', '/kpis', 'KPI Scorecards'],
        ['finance.view', '/finance', 'Financial Management'],
        ['sales.view', '/sales', 'Sales & Marketing'],
        ['customers.view', '/customers', 'Customer Success'],
        ['service.view', '/service', 'Service Operations'],
        ['people.view', '/people', 'People Management'],
        ['rocks.view', '/rocks', 'Quarterly Rocks'],
        ['meetings.view', '/meetings', 'Level 10 Meetings'],
        ['work.view', '/work', 'Issues & To-Dos'],
        ['ma.view', '/acquisitions', 'M&A Integration'],
        ['strategy.view', '/strategy', 'Strategic Planning'],
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMS = [
        'ceo' => ['*'],
        'admin' => [
            'dashboard.view', 'kpi.view', 'kpi.manage',
            'finance.view', 'sales.view', 'customers.view', 'service.view', 'people.view',
            'rocks.view', 'meetings.view', 'work.view', 'ma.view', 'strategy.view',
            'admin.users', 'admin.integrations', 'admin.audit',
        ],
        'cfo' => [
            'dashboard.view', 'kpi.view', 'kpi.enter', 'kpi.manage',
            'finance.view', 'finance.edit', 'strategy.view', 'ma.view',
            'meetings.view', 'work.view',
        ],
        'coo' => [
            'dashboard.view', 'kpi.view', 'kpi.enter', 'kpi.manage',
            'service.view', 'service.edit', 'people.view', 'people.edit',
            'rocks.view', 'rocks.edit', 'meetings.view', 'meetings.edit',
            'work.view', 'work.edit', 'customers.view', 'strategy.view',
            'ma.view', 'ma.edit',
        ],
        'cro' => [
            'dashboard.view', 'kpi.view', 'kpi.enter', 'kpi.manage',
            'sales.view', 'sales.edit', 'customers.view', 'customers.edit',
            'rocks.view', 'rocks.edit', 'meetings.view', 'meetings.edit',
            'work.view', 'work.edit',
        ],
        'department_head' => [
            'dashboard.view', 'kpi.view', 'kpi.enter', 'kpi.manage',
            'rocks.view', 'rocks.edit', 'meetings.view', 'meetings.edit',
            'work.view', 'work.edit', 'strategy.view',
        ],
        'manager' => [
            'dashboard.view', 'kpi.view', 'kpi.enter',
            'rocks.view', 'meetings.view', 'work.view', 'work.edit',
        ],
        'employee' => ['work.view', 'work.complete_own', 'rocks.view', 'strategy.view'],
        'board' => [
            'dashboard.view', 'kpi.view', 'finance.view', 'strategy.view', 'rocks.view', 'ma.view',
        ],
    ];

    /** @var array<string, list<string>> */
    private const DEPT_HEAD_EXTRA = [
        'finance' => ['finance.view', 'finance.edit'],
        'sales' => ['sales.view', 'sales.edit'],
        'marketing' => ['sales.view', 'sales.edit'],
        'customer_success' => ['customers.view', 'customers.edit'],
        'service' => ['service.view', 'service.edit'],
        'people' => ['people.view', 'people.edit'],
        'corpdev' => ['ma.view', 'ma.edit'],
        'strategy' => ['strategy.view', 'strategy.edit'],
    ];

    /** @var array<string, list<string>> */
    private const MANAGER_EXTRA = [
        'finance' => ['finance.view'],
        'sales' => ['sales.view', 'sales.edit'],
        'marketing' => ['sales.view'],
        'customer_success' => ['customers.view', 'customers.edit'],
        'service' => ['service.view', 'service.edit'],
        'people' => ['people.view'],
        'corpdev' => ['ma.view'],
    ];

    public static function can(string $permission, ?array $user = null): bool
    {
        $user ??= Auth::user();
        if ($user === null) {
            return false;
        }
        if ((int) $user['is_read_only'] === 1 && preg_match('/\.(edit|enter|manage)$/', $permission) === 1) {
            return false;
        }
        if ((int) $user['is_read_only'] === 1 && $permission === 'work.edit') {
            return false;
        }
        $granted = self::granted($user);
        if (in_array('*', $granted, true) || in_array($permission, $granted, true)) {
            return true;
        }
        return false;
    }

    /** @return list<array{href:string,label:string}> */
    public static function navigation(): array
    {
        if (!Auth::check()) {
            return [];
        }
        $items = [];
        foreach (self::MODULES as [$permission, $href, $label]) {
            if (self::can($permission)) {
                $items[] = ['href' => $href, 'label' => $label];
            }
        }
        return $items;
    }

    /** @return list<array{href:string,label:string}> */
    public static function adminNavigation(): array
    {
        if (!Auth::check()) {
            return [];
        }
        $items = [];
        if (self::can('admin.users')) {
            $items[] = ['href' => '/admin/users', 'label' => 'Users'];
        }
        if (self::can('admin.integrations')) {
            $items[] = ['href' => '/admin/integrations', 'label' => 'Integrations'];
        }
        if (self::can('admin.audit')) {
            $items[] = ['href' => '/admin/audit', 'label' => 'Audit log'];
        }
        return $items;
    }

    public static function homePath(?array $user = null): string
    {
        $user ??= Auth::user();
        if ($user === null) {
            return '/login';
        }
        if ($user['role_code'] === 'employee') {
            return '/work';
        }
        foreach (self::MODULES as [$permission, $href]) {
            if (self::can($permission, $user)) {
                return $href;
            }
        }
        return '/account/security';
    }

    /** @param array<string, mixed> $user @return list<string> */
    private static function granted(array $user): array
    {
        $role = (string) $user['role_code'];
        $perms = self::ROLE_PERMS[$role] ?? [];
        $dept = (string) ($user['department_code'] ?? '');
        if ($role === 'department_head') {
            $perms = array_merge($perms, self::DEPT_HEAD_EXTRA[$dept] ?? []);
        }
        if ($role === 'manager') {
            $perms = array_merge($perms, self::MANAGER_EXTRA[$dept] ?? []);
        }
        return $perms;
    }
}
