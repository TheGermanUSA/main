<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Domain\Access;
use App\Domain\ValidationException;

final class RockController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('rocks.view');
        $user = Auth::user();
        [$sql, $paramsSql] = Access::rockScope($user);
        $rocks = Database::all(
            "SELECT r.*, u.name AS owner_name, d.name AS department_name
             FROM quarterly_rocks r
             LEFT JOIN users u ON u.id = r.owner_user_id
             LEFT JOIN departments d ON d.id = r.department_id
             WHERE {$sql}
             ORDER BY r.company_level DESC, r.percent_complete DESC, r.id",
            $paramsSql
        );
        $this->render('rocks/index', [
            'title' => 'Quarterly Rocks',
            'rocks' => $rocks,
            'canEdit' => \App\Core\Rbac::can('rocks.edit'),
            'departments' => Access::departments(),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function show(array $params): void
    {
        Auth::require('rocks.view');
        $rock = $this->visible((int) $params['id']);
        $this->render('rocks/show', [
            'title' => $rock['title'],
            'rock' => $rock,
            'milestones' => Database::all(
                'SELECT * FROM rock_milestones WHERE rock_id = ? ORDER BY sort_order, id',
                [$rock['id']]
            ),
            'canEdit' => Access::canEditRock(Auth::user(), $rock),
            'departments' => Access::departments(),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function store(array $params = []): void
    {
        Auth::require('rocks.edit');
        try {
            $id = $this->write(null);
            Flash::set('success', 'Rock created.');
            redirect('/rocks/' . $id);
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
            redirect('/rocks');
        }
    }

    /** @param array<string, mixed> $params */
    public function update(array $params): void
    {
        $rock = $this->visible((int) $params['id']);
        if (!Access::canEditRock(Auth::user(), $rock)) {
            Http::abort(403, 'You cannot edit this rock.');
        }
        try {
            $this->write((int) $rock['id']);
            Flash::set('success', 'Rock updated.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/rocks/' . $rock['id']);
    }

    /** @param array<string, mixed> $params */
    public function milestone(array $params): void
    {
        $rock = $this->visible((int) $params['id']);
        if (!Access::canEditRock(Auth::user(), $rock)) {
            Http::abort(403, 'You cannot edit this rock.');
        }
        $title = post_string('title');
        if ($title === '') {
            Flash::set('danger', 'Milestone title is required.');
            redirect('/rocks/' . $rock['id']);
        }
        $sort = (int) Database::one('SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM rock_milestones WHERE rock_id = ?', [$rock['id']])['n'];
        $id = Database::insert(
            'INSERT INTO rock_milestones (rock_id, title, due_date, done, sort_order) VALUES (?, ?, ?, ?, ?)',
            [$rock['id'], $title, post_date('due_date'), isset($_POST['done']) ? 1 : 0, $sort]
        );
        Audit::log('rock.milestone', 'rock_milestone', $id, $title);
        Flash::set('success', 'Milestone added.');
        redirect('/rocks/' . $rock['id']);
    }

    /** @param array<string, mixed> $params */
    public function toggleMilestone(array $params): void
    {
        $row = Database::one(
            'SELECT m.*, r.owner_user_id, r.department_id FROM rock_milestones m JOIN quarterly_rocks r ON r.id = m.rock_id WHERE m.id = ?',
            [(int) $params['id']]
        );
        if ($row === null) {
            Http::abort(404, 'Milestone not found.');
        }
        $this->visible((int) $row['rock_id']);
        if (!Access::canEditRock(Auth::user(), $row)) {
            Http::abort(403, 'You cannot edit this milestone.');
        }
        $done = (int) $row['done'] === 1 ? 0 : 1;
        Database::exec('UPDATE rock_milestones SET done = ? WHERE id = ?', [$done, $row['id']]);
        Audit::log('rock.milestone_toggle', 'rock_milestone', $row['id'], $row['title'] . ($done ? ' done' : ' reopened'));
        Flash::set('success', $done ? 'Milestone marked done.' : 'Milestone reopened.');
        redirect('/rocks/' . $row['rock_id']);
    }

    private function visible(int $id): array
    {
        Auth::require('rocks.view');
        [$sql, $params] = Access::rockScope(Auth::user());
        $params[] = $id;
        $rock = Database::one(
            "SELECT r.*, u.name AS owner_name, d.name AS department_name
             FROM quarterly_rocks r
             LEFT JOIN users u ON u.id = r.owner_user_id
             LEFT JOIN departments d ON d.id = r.department_id
             WHERE {$sql} AND r.id = ?",
            $params
        );
        if ($rock === null) {
            Http::abort(404, 'Rock not found.');
        }
        return $rock;
    }

    private function write(?int $id): int
    {
        $title = post_string('title');
        $quarter = post_string('quarter');
        $percent = post_float('percent_complete');
        $status = post_string('status');
        if ($title === '' || !preg_match('/^\d{4}-Q[1-4]$/', $quarter) || $percent === null) {
            throw new ValidationException('Title, quarter (YYYY-Q#), and percent complete are required.');
        }
        if ($percent < 0 || $percent > 100 || !in_array($status, ['on_track', 'off_track', 'complete', 'not_started'], true)) {
            throw new ValidationException('Percent must be 0 to 100 and status must be valid.');
        }
        $user = Auth::user();
        $departmentId = post_int('department_id');
        if (in_array($user['role_code'], ['department_head', 'manager'], true)) {
            $departmentId = (int) $user['department_id'];
        }
        $companyLevel = 0;
        if ($id !== null) {
            $existing = Database::one('SELECT company_level FROM quarterly_rocks WHERE id = ?', [$id]);
            $companyLevel = (int) ($existing['company_level'] ?? 0);
        }
        if (in_array($user['role_code'], ['ceo', 'coo'], true)) {
            $companyLevel = isset($_POST['company_level']) ? 1 : 0;
        }
        $fields = [
            $title,
            post_string('description') !== '' ? post_string('description') : null,
            $quarter,
            $departmentId,
            post_int('owner_user_id'),
            $companyLevel,
            $percent,
            $status,
            post_date('due_date'),
        ];
        if ($id === null) {
            $newId = Database::insert(
                'INSERT INTO quarterly_rocks (title, description, quarter, department_id, owner_user_id, company_level, percent_complete, status, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $fields
            );
            Audit::log('rock.create', 'quarterly_rock', $newId, $title);
            return $newId;
        }
        Database::exec(
            'UPDATE quarterly_rocks
             SET title = ?, description = ?, quarter = ?, department_id = ?, owner_user_id = ?, company_level = ?, percent_complete = ?, status = ?, due_date = ?
             WHERE id = ?',
            array_merge($fields, [$id])
        );
        Audit::log('rock.update', 'quarterly_rock', $id, $title, null, ['percent' => $percent, 'status' => $status]);
        return $id;
    }
}
