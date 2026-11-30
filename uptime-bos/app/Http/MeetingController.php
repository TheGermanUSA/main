<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Domain\Access;
use App\Domain\MeetingService;
use App\Domain\ValidationException;

final class MeetingController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('meetings.view');
        $this->render('meetings/index', [
            'title' => 'Level 10 Meetings',
            'meetings' => MeetingService::listFor(Auth::user()),
            'canEdit' => \App\Core\Rbac::can('meetings.edit'),
            'departments' => Access::departments(),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function show(array $params): void
    {
        $meeting = $this->visible((int) $params['id']);
        $user = Auth::user();
        $this->render('meetings/show', [
            'title' => $meeting['title'],
            'meeting' => $meeting,
            'canEdit' => MeetingService::canEdit($user, $meeting),
            'scorecard' => Database::all(
                'SELECT s.*, d.name, d.code, d.unit, m.actual_value, m.target_value
                 FROM meeting_scorecards s
                 JOIN kpi_definitions d ON d.id = s.kpi_id
                 LEFT JOIN kpi_measurements m ON m.id = s.measurement_id
                 WHERE s.meeting_id = ?
                 ORDER BY s.status DESC, d.sort_order',
                [$meeting['id']]
            ),
            'issues' => Database::all(
                'SELECT i.*, u.name AS owner_name
                 FROM meeting_issues mi
                 JOIN issues i ON i.id = mi.issue_id
                 LEFT JOIN users u ON u.id = i.owner_user_id
                 WHERE mi.meeting_id = ?
                 ORDER BY FIELD(i.status, "open","discussing","solved","dropped"), FIELD(i.priority, "high","medium","low")',
                [$meeting['id']]
            ),
            'todos' => Database::all(
                'SELECT t.*, u.name AS assignee_name
                 FROM meeting_todos mt
                 JOIN todos t ON t.id = mt.todo_id
                 LEFT JOIN users u ON u.id = t.assignee_user_id
                 WHERE mt.meeting_id = ?
                 ORDER BY FIELD(t.status, "open","done","dropped"), t.due_date',
                [$meeting['id']]
            ),
            'rocks' => Database::all(
                'SELECT r.*, u.name AS owner_name FROM quarterly_rocks r
                 LEFT JOIN users u ON u.id = r.owner_user_id
                 WHERE r.company_level = 1 OR r.department_id <=> ?
                 ORDER BY r.company_level DESC, r.id',
                [$meeting['department_id']]
            ),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function store(array $params = []): void
    {
        Auth::require('meetings.edit');
        $user = Auth::user();
        try {
            $title = post_string('title');
            $type = post_string('meeting_type');
            $when = post_string('scheduled_at');
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $when) ?: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $when);
            if ($title === '' || $dt === false || !in_array($type, ['level10', 'departmental', 'board'], true)) {
                throw new ValidationException('Title, type, and meeting time are required.');
            }
            $departmentId = post_int('department_id');
            if (!in_array($user['role_code'], ['ceo', 'coo'], true)) {
                $departmentId = (int) $user['department_id'];
            }
            $attendees = $_POST['attendee_ids'] ?? [];
            $attendeeIds = [];
            if (is_array($attendees)) {
                foreach ($attendees as $attendee) {
                    if (is_scalar($attendee) && ctype_digit((string) $attendee)) {
                        $attendeeIds[] = (int) $attendee;
                    }
                }
            }
            $id = MeetingService::create([
                'title' => $title,
                'meeting_type' => $type,
                'department_id' => $departmentId,
                'scheduled_at' => $dt->format('Y-m-d H:i:s'),
                'facilitator_user_id' => post_int('facilitator_user_id') ?? (int) $user['id'],
                'attendee_ids' => $attendeeIds,
            ], (int) $user['id']);
            Flash::set('success', 'Meeting created. Open to-dos and unresolved issues were carried in.');
            redirect('/meetings/' . $id);
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
            redirect('/meetings');
        }
    }

    /** @param array<string, mixed> $params */
    public function update(array $params): void
    {
        $meeting = $this->visible((int) $params['id']);
        if (!MeetingService::canEdit(Auth::user(), $meeting)) {
            Http::abort(403, 'You cannot edit this meeting.');
        }
        $section = post_string('section');
        $map = [
            'segue' => 'segue_notes',
            'headlines' => 'headlines',
            'scorecard' => 'scorecard_notes',
            'rocks' => 'rock_notes',
            'ids' => 'ids_notes',
        ];
        if (isset($map[$section])) {
            Database::exec(
                "UPDATE meetings SET {$map[$section]} = ?, status = IF(status = 'scheduled', 'in_progress', status) WHERE id = ?",
                [post_string('notes'), $meeting['id']]
            );
            Audit::log('meeting.section', 'meeting', $meeting['id'], 'Updated ' . $section);
            Flash::set('success', ucfirst($section) . ' saved.');
        } elseif ($section === 'rating') {
            $rating = post_float('rating');
            if ($rating === null || $rating < 1 || $rating > 10) {
                Flash::set('danger', 'Rate the meeting from 1 to 10.');
                redirect('/meetings/' . $meeting['id']);
            }
            $close = isset($_POST['close_meeting']);
            Database::exec(
                'UPDATE meetings SET rating = ?, rating_notes = ?, status = ? WHERE id = ?',
                [$rating, post_string('rating_notes') !== '' ? post_string('rating_notes') : null, $close ? 'closed' : 'in_progress', $meeting['id']]
            );
            Audit::log('meeting.rate', 'meeting', $meeting['id'], ($close ? 'Closed' : 'Rated') . ' at ' . $rating);
            Flash::set('success', $close ? 'Meeting closed. Anything still open will carry into the next one.' : 'Rating saved.');
        } elseif ($section === 'add_todo') {
            $title = post_string('title');
            if ($title === '') {
                Flash::set('danger', 'To-do title is required.');
                redirect('/meetings/' . $meeting['id']);
            }
            $todoId = Database::insert(
                'INSERT INTO todos (title, description, assignee_user_id, department_id, due_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $title,
                    post_string('description') !== '' ? post_string('description') : null,
                    post_int('assignee_user_id'),
                    $meeting['department_id'],
                    post_date('due_date'),
                    Auth::id(),
                ]
            );
            Database::exec('INSERT IGNORE INTO meeting_todos (meeting_id, todo_id) VALUES (?, ?)', [$meeting['id'], $todoId]);
            Audit::log('todo.create', 'todo', $todoId, $title);
            Flash::set('success', 'To-do added to this meeting.');
        } elseif ($section === 'add_issue') {
            $title = post_string('title');
            if ($title === '') {
                Flash::set('danger', 'Issue title is required.');
                redirect('/meetings/' . $meeting['id']);
            }
            $issueId = Database::insert(
                'INSERT INTO issues (title, description, department_id, owner_user_id, priority, identified_at, created_by)
                 VALUES (?, ?, ?, ?, ?, CURDATE(), ?)',
                [
                    $title,
                    post_string('description') !== '' ? post_string('description') : null,
                    $meeting['department_id'],
                    post_int('owner_user_id'),
                    in_array(post_string('priority'), ['low', 'medium', 'high'], true) ? post_string('priority') : 'medium',
                    Auth::id(),
                ]
            );
            Database::exec('INSERT IGNORE INTO meeting_issues (meeting_id, issue_id) VALUES (?, ?)', [$meeting['id'], $issueId]);
            Audit::log('issue.create', 'issue', $issueId, $title);
            Flash::set('success', 'Issue added. Work it through IDS below.');
        } else {
            Flash::set('danger', 'Unknown meeting section.');
        }
        redirect('/meetings/' . $meeting['id']);
    }

    private function visible(int $id): array
    {
        Auth::require('meetings.view');
        $meeting = MeetingService::find($id);
        if ($meeting === null || !MeetingService::canView(Auth::user(), $meeting)) {
            Http::abort(404, 'Meeting not found.');
        }
        return $meeting;
    }
}
