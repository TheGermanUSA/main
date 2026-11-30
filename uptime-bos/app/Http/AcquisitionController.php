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
use App\Domain\ValidationException;

final class AcquisitionController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('ma.view');
        $this->render('acquisitions/index', [
            'title' => 'M&A Integration',
            'acquisitions' => Database::all(
                'SELECT a.*, u.name AS owner_name,
                        (SELECT ROUND(AVG(percent_complete), 0) FROM integration_milestones m WHERE m.acquisition_id = a.id) AS milestone_avg
                 FROM acquisitions a
                 LEFT JOIN users u ON u.id = a.owner_user_id
                 ORDER BY a.close_date DESC, a.id DESC'
            ),
            'canEdit' => Rbac::can('ma.edit'),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function show(array $params): void
    {
        Auth::require('ma.view');
        $row = $this->find((int) $params['id']);
        $this->render('acquisitions/show', [
            'title' => $row['name'],
            'acquisition' => $row,
            'milestones' => Database::all(
                'SELECT m.*, u.name AS owner_name
                 FROM integration_milestones m
                 LEFT JOIN users u ON u.id = m.owner_user_id
                 WHERE m.acquisition_id = ?
                 ORDER BY m.due_date, m.id',
                [$row['id']]
            ),
            'canEdit' => Rbac::can('ma.edit'),
            'owners' => Access::users(),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function store(array $params = []): void
    {
        Auth::require('ma.edit');
        try {
            $name = post_string('name');
            $target = post_string('target_company');
            $status = post_string('status');
            if ($name === '' || $target === '' || !in_array($status, ['prospect', 'diligence', 'signed', 'integrating', 'complete'], true)) {
                throw new ValidationException('Name, target company, and status are required.');
            }
            $id = Database::insert(
                'INSERT INTO acquisitions (name, target_company, status, close_date, synergy_target, synergy_realized, owner_user_id, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $name, $target, $status, post_date('close_date'), post_float('synergy_target'),
                    post_float('synergy_realized'), post_int('owner_user_id'),
                    post_string('notes') !== '' ? post_string('notes') : null,
                ]
            );
            Audit::log('ma.create', 'acquisition', $id, $name);
            Flash::set('success', 'Acquisition added.');
            redirect('/acquisitions/' . $id);
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
            redirect('/acquisitions');
        }
    }

    /** @param array<string, mixed> $params */
    public function update(array $params): void
    {
        Auth::require('ma.edit');
        $row = $this->find((int) $params['id']);
        $status = post_string('status');
        if (!in_array($status, ['prospect', 'diligence', 'signed', 'integrating', 'complete'], true)) {
            Flash::set('danger', 'Status is not valid.');
            redirect('/acquisitions/' . $row['id']);
        }
        Database::exec(
            'UPDATE acquisitions
             SET status = ?, synergy_target = ?, synergy_realized = ?, owner_user_id = ?, notes = ?
             WHERE id = ?',
            [
                $status,
                post_float('synergy_target'),
                post_float('synergy_realized'),
                post_int('owner_user_id'),
                post_string('notes') !== '' ? post_string('notes') : $row['notes'],
                $row['id'],
            ]
        );
        Audit::log('ma.update', 'acquisition', $row['id'], $row['name'] . ' updated');
        Flash::set('success', 'Acquisition updated.');
        redirect('/acquisitions/' . $row['id']);
    }

    /** @param array<string, mixed> $params */
    public function milestone(array $params): void
    {
        Auth::require('ma.edit');
        $row = $this->find((int) $params['id']);
        $title = post_string('title');
        $percent = post_float('percent_complete');
        $status = post_string('status');
        if ($title === '' || $percent === null || $percent < 0 || $percent > 100 || !in_array($status, ['not_started', 'in_progress', 'complete', 'blocked'], true)) {
            Flash::set('danger', 'Milestone title, percent, and status are required.');
            redirect('/acquisitions/' . $row['id']);
        }
        $id = Database::insert(
            'INSERT INTO integration_milestones (acquisition_id, title, due_date, percent_complete, status, owner_user_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $row['id'], $title, post_date('due_date'), $percent, $status, post_int('owner_user_id'),
                post_string('notes') !== '' ? post_string('notes') : null,
            ]
        );
        Audit::log('ma.milestone', 'integration_milestone', $id, $title);
        Flash::set('success', 'Integration milestone added.');
        redirect('/acquisitions/' . $row['id']);
    }

    private function find(int $id): array
    {
        $row = Database::one(
            'SELECT a.*, u.name AS owner_name FROM acquisitions a LEFT JOIN users u ON u.id = a.owner_user_id WHERE a.id = ?',
            [$id]
        );
        if ($row === null) {
            Http::abort(404, 'Acquisition not found.');
        }
        return $row;
    }
}
