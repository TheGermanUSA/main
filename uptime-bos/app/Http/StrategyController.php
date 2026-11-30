<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Rbac;
use App\Domain\Access;
use App\Domain\KpiService;
use App\Domain\ValidationException;

final class StrategyController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('strategy.view');
        $user = Auth::user();
        $goalSql = 'SELECT g.*, u.name AS owner_name FROM strategic_goals g LEFT JOIN users u ON u.id = g.owner_user_id';
        $goalParams = [];
        if ($user['role_code'] === 'employee') {
            $goalSql .= ' WHERE g.horizon IN ("vision","annual") OR g.owner_user_id = ?';
            $goalParams[] = $user['id'];
        }
        $goalSql .= ' ORDER BY FIELD(g.horizon, "vision","annual","budget","long_term","quarter"), g.sort_order, g.id';
        $this->render('strategy/index', [
            'title' => 'Strategic Planning',
            'goals' => Database::all($goalSql, $goalParams),
            'values' => Database::all('SELECT * FROM company_values ORDER BY sort_order, id'),
            'seats' => Database::all(
                'SELECT a.*, u.name AS person_name, d.name AS department_name, p.seat_title AS reports_to_title
                 FROM accountability_chart a
                 LEFT JOIN users u ON u.id = a.user_id
                 LEFT JOIN departments d ON d.id = a.department_id
                 LEFT JOIN accountability_chart p ON p.id = a.reports_to_id
                 ORDER BY a.sort_order, a.id'
            ),
            'sops' => Database::all(
                'SELECT s.*, d.name AS department_name, u.name AS owner_name
                 FROM sops s
                 LEFT JOIN departments d ON d.id = s.department_id
                 LEFT JOIN users u ON u.id = s.owner_user_id
                 ORDER BY s.code'
            ),
            'scorecard' => $user['role_code'] === 'employee' ? [] : KpiService::listVisible($user, null, true),
            'canEdit' => Rbac::can('strategy.edit') || $user['role_code'] === 'ceo',
            'departments' => Access::departments(),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function save(array $params = []): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        if ($user['role_code'] !== 'ceo' && !Rbac::can('strategy.edit')) {
            \App\Core\Http::abort(403, 'Only leadership can change the strategic plan.');
        }
        $action = post_string('action');
        try {
            if ($action === 'goal') {
                $this->saveGoal();
            } elseif ($action === 'value') {
                $this->saveValue();
            } elseif ($action === 'seat') {
                $this->saveSeat();
            } elseif ($action === 'sop') {
                $this->saveSop();
            } else {
                throw new ValidationException('Unknown strategy action.');
            }
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/strategy');
    }

    private function saveGoal(): void
    {
        $title = post_string('title');
        $horizon = post_string('horizon');
        if ($title === '' || !in_array($horizon, ['vision', 'annual', 'quarter', 'long_term', 'budget'], true)) {
            throw new ValidationException('Goal title and horizon are required.');
        }
        $year = post_int('fiscal_year');
        $id = Database::insert(
            'INSERT INTO strategic_goals (horizon, title, description, metric, target_value, fiscal_year, owner_user_id, status, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?)',
            [
                $horizon, $title,
                post_string('description') !== '' ? post_string('description') : null,
                post_string('metric') !== '' ? post_string('metric') : null,
                post_string('target_value') !== '' ? post_string('target_value') : null,
                $year, post_int('owner_user_id'), post_int('sort_order') ?? 100,
            ]
        );
        Audit::log('strategy.goal', 'strategic_goal', $id, $title);
        Flash::set('success', 'Goal added.');
    }

    private function saveValue(): void
    {
        $title = post_string('title');
        if ($title === '') {
            throw new ValidationException('Value title is required.');
        }
        $id = Database::insert(
            'INSERT INTO company_values (title, description, sort_order) VALUES (?, ?, ?)',
            [$title, post_string('description') !== '' ? post_string('description') : null, post_int('sort_order') ?? 100]
        );
        Audit::log('strategy.value', 'company_value', $id, $title);
        Flash::set('success', 'Value added.');
    }

    private function saveSeat(): void
    {
        $title = post_string('seat_title');
        if ($title === '') {
            throw new ValidationException('Seat title is required.');
        }
        $id = Database::insert(
            'INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $title,
                post_string('roles_responsibilities') !== '' ? post_string('roles_responsibilities') : null,
                post_int('user_id'),
                post_int('reports_to_id'),
                post_int('department_id'),
                post_int('sort_order') ?? 100,
            ]
        );
        Audit::log('strategy.seat', 'accountability_chart', $id, $title);
        Flash::set('success', 'Accountability seat added.');
    }

    private function saveSop(): void
    {
        $code = strtoupper(post_string('code'));
        $title = post_string('title');
        $body = post_string('body');
        if (!preg_match('/^[A-Z0-9-]{3,32}$/', $code) || $title === '' || $body === '') {
            throw new ValidationException('SOP code, title, and body are required.');
        }
        if (Database::one('SELECT id FROM sops WHERE code = ?', [$code]) !== null) {
            throw new ValidationException('That SOP code already exists.');
        }
        $id = Database::insert(
            'INSERT INTO sops (code, title, department_id, body, owner_user_id, version) VALUES (?, ?, ?, ?, ?, ?)',
            [
                $code, $title, post_int('department_id'), $body, post_int('owner_user_id'),
                post_string('version') !== '' ? post_string('version') : '1.0',
            ]
        );
        Audit::log('strategy.sop', 'sop', $id, $code);
        Flash::set('success', 'Process document added.');
    }
}
