<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Rbac;
use App\Domain\Access;
use App\Domain\MeetingService;
use App\Domain\ValidationException;

final class WorkController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('work.view');
        $user = Auth::user();
        [$issueSql, $issueParams] = Access::issueScope($user);
        [$todoSql, $todoParams] = Access::todoScope($user);
        $goals = [];
        if ($user['role_code'] === 'employee') {
            $goals = Database::all(
                'SELECT * FROM strategic_goals WHERE owner_user_id = ? AND status = "active" ORDER BY sort_order, id',
                [$user['id']]
            );
        }
        $this->render('work/index', [
            'title' => 'Issues & To-Dos',
            'issues' => Database::all(
                "SELECT i.*, u.name AS owner_name, d.name AS department_name
                 FROM issues i
                 LEFT JOIN users u ON u.id = i.owner_user_id
                 LEFT JOIN departments d ON d.id = i.department_id
                 WHERE {$issueSql}
                 ORDER BY FIELD(i.status, 'open','discussing','solved','dropped'), FIELD(i.priority,'high','medium','low'), i.id DESC",
                $issueParams
            ),
            'todos' => Database::all(
                "SELECT t.*, u.name AS assignee_name
                 FROM todos t
                 LEFT JOIN users u ON u.id = t.assignee_user_id
                 WHERE {$todoSql}
                 ORDER BY FIELD(t.status, 'open','done','dropped'), t.due_date, t.id DESC",
                $todoParams
            ),
            'goals' => $goals,
            'canEdit' => Rbac::can('work.edit'),
            'canComplete' => Rbac::can('work.edit') || Rbac::can('work.complete_own'),
            'departments' => Access::departments(),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function storeIssue(array $params = []): void
    {
        Auth::require('work.edit');
        try {
            $title = post_string('title');
            $priority = post_string('priority');
            if ($title === '' || !in_array($priority, ['low', 'medium', 'high'], true)) {
                throw new ValidationException('Title and priority are required.');
            }
            $user = Auth::user();
            $departmentId = post_int('department_id');
            if (!in_array($user['role_code'], ['ceo', 'coo', 'cro'], true)) {
                $departmentId = (int) $user['department_id'];
            }
            $id = Database::insert(
                'INSERT INTO issues (title, description, department_id, owner_user_id, priority, identified_at, created_by)
                 VALUES (?, ?, ?, ?, ?, COALESCE(?, CURDATE()), ?)',
                [
                    $title,
                    post_string('description') !== '' ? post_string('description') : null,
                    $departmentId,
                    post_int('owner_user_id'),
                    $priority,
                    post_date('identified_at'),
                    $user['id'],
                ]
            );
            MeetingService::attachIssueToOpenMeetings($id);
            Audit::log('issue.create', 'issue', $id, $title);
            Flash::set('success', 'Issue opened and added to the current Level 10.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect(safe_return('/work'));
    }

    /** @param array<string, mixed> $params */
    public function updateIssue(array $params): void
    {
        Auth::require('work.edit');
        $user = Auth::user();
        [$sql, $scopeParams] = Access::issueScope($user);
        $scopeParams[] = (int) $params['id'];
        $issue = Database::one("SELECT * FROM issues i WHERE {$sql} AND i.id = ?", $scopeParams);
        if ($issue === null) {
            Http::abort(404, 'Issue not found.');
        }
        $status = post_string('status');
        if (!in_array($status, ['open', 'discussing', 'solved', 'dropped'], true)) {
            Flash::set('danger', 'Status is not valid.');
            redirect(safe_return('/work'));
        }
        $solution = post_string('solution');
        if ($status === 'solved' && $solution === '') {
            Flash::set('danger', 'A solved issue needs a solution note.');
            redirect(safe_return('/work'));
        }
        Database::exec(
            'UPDATE issues
             SET status = ?, discussed_notes = ?, solution = ?, owner_user_id = COALESCE(?, owner_user_id),
                 priority = ?, solved_at = CASE WHEN ? = "solved" THEN COALESCE(solved_at, NOW()) ELSE NULL END
             WHERE id = ?',
            [
                $status,
                post_string('discussed_notes') !== '' ? post_string('discussed_notes') : $issue['discussed_notes'],
                $solution !== '' ? $solution : $issue['solution'],
                post_int('owner_user_id'),
                in_array(post_string('priority'), ['low', 'medium', 'high'], true) ? post_string('priority') : $issue['priority'],
                $status,
                $issue['id'],
            ]
        );
        Audit::log('issue.update', 'issue', $issue['id'], $issue['title'] . ' → ' . $status, ['status' => $issue['status']], ['status' => $status]);
        Flash::set('success', 'Issue updated.');
        redirect(safe_return('/work'));
    }

    /** @param array<string, mixed> $params */
    public function storeTodo(array $params = []): void
    {
        Auth::require('work.edit');
        $title = post_string('title');
        if ($title === '') {
            Flash::set('danger', 'To-do title is required.');
            redirect(safe_return('/work'));
        }
        $user = Auth::user();
        $departmentId = post_int('department_id');
        if (!in_array($user['role_code'], ['ceo', 'coo', 'cro'], true)) {
            $departmentId = (int) $user['department_id'];
        }
        $id = Database::insert(
            'INSERT INTO todos (title, description, assignee_user_id, department_id, due_date, issue_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $title,
                post_string('description') !== '' ? post_string('description') : null,
                post_int('assignee_user_id'),
                $departmentId,
                post_date('due_date'),
                post_int('issue_id'),
                $user['id'],
            ]
        );
        MeetingService::attachTodoToOpenMeetings($id);
        Audit::log('todo.create', 'todo', $id, $title);
        Flash::set('success', 'To-do assigned.');
        redirect(safe_return('/work'));
    }

    /** @param array<string, mixed> $params */
    public function updateTodo(array $params): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        [$sql, $scopeParams] = Access::todoScope($user);
        $scopeParams[] = (int) $params['id'];
        $todo = Database::one("SELECT * FROM todos t WHERE {$sql} AND t.id = ?", $scopeParams);
        if ($todo === null) {
            Http::abort(404, 'To-do not found.');
        }
        $status = post_string('status');
        if (!in_array($status, ['open', 'done', 'dropped'], true)) {
            Flash::set('danger', 'Status is not valid.');
            redirect(safe_return('/work'));
        }
        $ownOnly = !Rbac::can('work.edit') && Rbac::can('work.complete_own');
        if ($ownOnly) {
            if ((int) $todo['assignee_user_id'] !== (int) $user['id'] || !in_array($status, ['open', 'done'], true)) {
                Http::abort(403, 'You can update only your own to-dos.');
            }
        } elseif (!Rbac::can('work.edit')) {
            Http::abort(403, 'You cannot update to-dos.');
        }
        Database::exec(
            'UPDATE todos SET status = ?, completed_at = CASE WHEN ? = "done" THEN COALESCE(completed_at, NOW()) ELSE NULL END WHERE id = ?',
            [$status, $status, $todo['id']]
        );
        Audit::log('todo.update', 'todo', $todo['id'], $todo['title'] . ' → ' . $status);
        Flash::set('success', $status === 'done' ? 'To-do completed.' : 'To-do updated.');
        redirect(safe_return('/work'));
    }
}
