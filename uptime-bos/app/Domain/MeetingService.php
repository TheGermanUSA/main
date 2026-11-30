<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Rbac;

final class MeetingService
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT m.*, d.name AS department_name, u.name AS facilitator_name
             FROM meetings m
             LEFT JOIN departments d ON d.id = m.department_id
             LEFT JOIN users u ON u.id = m.facilitator_user_id
             WHERE m.id = ?',
            [$id]
        );
    }

    /** @param array<string, mixed> $user @return list<array<string, mixed>> */
    public static function listFor(array $user): array
    {
        [$scope, $params] = self::scope($user);
        return Database::all(
            "SELECT m.*, d.name AS department_name, u.name AS facilitator_name
             FROM meetings m
             LEFT JOIN departments d ON d.id = m.department_id
             LEFT JOIN users u ON u.id = m.facilitator_user_id
             WHERE {$scope}
             ORDER BY m.scheduled_at DESC",
            $params
        );
    }

    /** @param array<string, mixed> $user */
    public static function canView(array $user, array $meeting): bool
    {
        if (!Rbac::can('meetings.view', $user)) {
            return false;
        }
        [$scope, $params] = self::scope($user);
        $params[] = (int) $meeting['id'];
        return Database::one("SELECT m.id FROM meetings m WHERE {$scope} AND m.id = ?", $params) !== null;
    }

    /** @param array<string, mixed> $user */
    public static function canEdit(array $user, array $meeting): bool
    {
        if (!Rbac::can('meetings.edit', $user)) {
            return false;
        }
        if ($meeting['status'] === 'closed') {
            return false;
        }
        if (in_array($user['role_code'], ['ceo', 'coo'], true)) {
            return true;
        }
        if ($meeting['department_id'] === null) {
            return (int) $meeting['facilitator_user_id'] === (int) $user['id'];
        }
        return (int) $meeting['department_id'] === (int) $user['department_id'];
    }

    /** @param array<string, mixed> $user @return array{0:string,1:list<mixed>} */
    private static function scope(array $user): array
    {
        $role = (string) $user['role_code'];
        if (in_array($role, ['ceo', 'coo', 'admin'], true)) {
            return ['1=1', []];
        }
        if ($role === 'cfo') {
            return ['(m.department_id IS NULL OR m.department_id = ?)', [(int) $user['department_id']]];
        }
        if ($role === 'cro') {
            return [
                '(m.department_id IS NULL OR m.department_id IN (SELECT id FROM departments WHERE code IN ("sales","marketing","customer_success")))',
                [],
            ];
        }
        if (in_array($role, ['department_head', 'manager'], true)) {
            return ['(m.department_id IS NULL OR m.department_id = ?)', [(int) $user['department_id']]];
        }
        return ['m.id IN (SELECT meeting_id FROM meeting_attendees WHERE user_id = ?)', [(int) $user['id']]];
    }

    /** @param array<string, mixed> $data */
    public static function create(array $data, int $userId): int
    {
        return Database::transaction(function () use ($data, $userId): int {
            $id = Database::insert(
                'INSERT INTO meetings (title, meeting_type, department_id, scheduled_at, facilitator_user_id, status)
                 VALUES (?, ?, ?, ?, ?, "scheduled")',
                [
                    $data['title'],
                    $data['meeting_type'],
                    $data['department_id'],
                    $data['scheduled_at'],
                    $data['facilitator_user_id'],
                ]
            );
            foreach ($data['attendee_ids'] as $attendeeId) {
                Database::exec(
                    'INSERT IGNORE INTO meeting_attendees (meeting_id, user_id) VALUES (?, ?)',
                    [$id, $attendeeId]
                );
            }
            self::attachOpenItems($id, $data['department_id'] === null ? null : (int) $data['department_id']);
            self::snapshotScorecard($id, $data['department_id'] === null ? null : (int) $data['department_id']);
            Audit::log('meeting.create', 'meeting', $id, (string) $data['title']);
            return $id;
        });
    }

    public static function attachOpenItems(int $meetingId, ?int $departmentId): void
    {
        $issueSql = "SELECT id FROM issues WHERE status IN ('open','discussing') AND carry_forward = 1";
        $todoSql = "SELECT id FROM todos WHERE status = 'open'";
        $params = [];
        if ($departmentId !== null) {
            $issueSql .= ' AND (department_id IS NULL OR department_id = ?)';
            $todoSql .= ' AND (department_id IS NULL OR department_id = ?)';
            $params[] = $departmentId;
        }
        foreach (Database::all($issueSql, $params) as $issue) {
            Database::exec(
                'INSERT IGNORE INTO meeting_issues (meeting_id, issue_id) VALUES (?, ?)',
                [$meetingId, $issue['id']]
            );
        }
        foreach (Database::all($todoSql, $params) as $todo) {
            Database::exec(
                'INSERT IGNORE INTO meeting_todos (meeting_id, todo_id) VALUES (?, ?)',
                [$meetingId, $todo['id']]
            );
        }
    }

    public static function attachIssueToOpenMeetings(int $issueId): void
    {
        $issue = Database::one('SELECT department_id FROM issues WHERE id = ?', [$issueId]);
        if ($issue === null) {
            return;
        }
        $meetings = Database::all(
            "SELECT id, department_id FROM meetings WHERE status IN ('scheduled','in_progress') AND meeting_type = 'level10'"
        );
        foreach ($meetings as $meeting) {
            if ($meeting['department_id'] !== null && (int) $meeting['department_id'] !== (int) $issue['department_id']) {
                continue;
            }
            Database::exec(
                'INSERT IGNORE INTO meeting_issues (meeting_id, issue_id) VALUES (?, ?)',
                [$meeting['id'], $issueId]
            );
        }
    }

    public static function attachTodoToOpenMeetings(int $todoId): void
    {
        $todo = Database::one('SELECT department_id FROM todos WHERE id = ?', [$todoId]);
        if ($todo === null) {
            return;
        }
        $meetings = Database::all(
            "SELECT id, department_id FROM meetings WHERE status IN ('scheduled','in_progress')"
        );
        foreach ($meetings as $meeting) {
            if ($meeting['department_id'] !== null && (int) $meeting['department_id'] !== (int) $todo['department_id']) {
                continue;
            }
            Database::exec(
                'INSERT IGNORE INTO meeting_todos (meeting_id, todo_id) VALUES (?, ?)',
                [$meeting['id'], $todoId]
            );
        }
    }

    public static function snapshotScorecard(int $meetingId, ?int $departmentId): void
    {
        $sql = 'SELECT d.id AS kpi_id, m.id AS measurement_id, m.status
                FROM kpi_definitions d
                JOIN kpi_measurements m ON m.id = (
                    SELECT m2.id FROM kpi_measurements m2
                    WHERE m2.kpi_id = d.id AND m2.is_current = 1
                    ORDER BY m2.period_end DESC, m2.id DESC LIMIT 1
                )
                WHERE d.active = 1 AND m.status IN ("yellow","red")';
        $params = [];
        if ($departmentId === null) {
            $sql .= ' AND d.show_on_company_scorecard = 1';
        } else {
            $sql .= ' AND (d.department_id = ? OR d.show_on_company_scorecard = 1)';
            $params[] = $departmentId;
        }
        foreach (Database::all($sql, $params) as $row) {
            Database::exec(
                'INSERT INTO meeting_scorecards (meeting_id, kpi_id, measurement_id, status, exception_flag)
                 VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE measurement_id = VALUES(measurement_id), status = VALUES(status), exception_flag = 1',
                [$meetingId, $row['kpi_id'], $row['measurement_id'], $row['status']]
            );
        }
    }
}
