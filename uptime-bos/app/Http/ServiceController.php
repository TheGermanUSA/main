<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Rbac;
use App\Domain\Format;
use App\Domain\KpiMath;
use App\Domain\KpiService;
use App\Domain\Periods;
use App\Domain\ValidationException;

final class ServiceController extends Controller
{
    /** @var array<string, string> */
    private const MAP = [
        'sla_pct' => 'SLA_COMPLIANCE',
        'first_response_minutes' => 'FIRST_RESPONSE',
        'tickets_resolved' => 'TICKETS_RESOLVED',
        'backlog' => 'BACKLOG',
        'utilization_pct' => 'UTILIZATION',
        'mttr_minutes' => 'MTTR',
    ];

    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('service.view');
        [$start, $end] = Periods::current('weekly');
        $this->render('service/index', [
            'title' => 'Service Operations',
            'kpis' => KpiService::listVisible(Auth::user(), 'service'),
            'snapshots' => Database::all('SELECT * FROM service_snapshots ORDER BY period_end DESC LIMIT 8'),
            'canEdit' => Rbac::can('service.edit'),
            'periodStart' => $start,
            'periodEnd' => $end,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function entry(array $params = []): void
    {
        Auth::require('service.edit');
        $user = Auth::user();
        $start = post_date('period_start');
        $end = post_date('period_end');
        $notes = post_string('notes');
        $values = [];
        foreach (self::MAP as $field => $code) {
            $values[$code] = post_float($field);
        }
        try {
            if ($start === null || $end === null) {
                throw new ValidationException('A weekly period is required.');
            }
            foreach (['SLA_COMPLIANCE', 'FIRST_RESPONSE', 'TICKETS_RESOLVED', 'BACKLOG', 'UTILIZATION'] as $required) {
                if ($values[$required] === null) {
                    throw new ValidationException('SLA, first response, tickets resolved, backlog, and utilization are required.');
                }
            }
            $prepared = [];
            foreach ($values as $code => $actual) {
                if ($actual === null) {
                    continue;
                }
                $kpi = KpiService::findByCode($code);
                if ($kpi === null || !KpiService::canEnter($user, $kpi)) {
                    throw new ValidationException('You cannot enter ' . $code . '.');
                }
                $target = KpiService::targetFor($kpi, $start, $end);
                $status = KpiMath::status((string) $kpi['polarity'], $actual, $target, (float) $kpi['green_ratio'], (float) $kpi['yellow_ratio']);
                if (in_array($status, ['yellow', 'red'], true) && $notes === '') {
                    throw new ValidationException(Format::statusLabel($status) . ' on ' . $kpi['name'] . '. Add a corrective note before saving the Monday pack.');
                }
                $prepared[] = [$kpi, $actual, $status];
            }
            foreach ($prepared as [$kpi, $actual]) {
                KpiService::record(
                    (int) $kpi['id'],
                    $start,
                    $end,
                    $actual,
                    'Monday service pack.',
                    $notes !== '' ? $notes : null,
                    'manual',
                    null,
                    (int) $user['id']
                );
            }
            Database::exec(
                'INSERT INTO service_snapshots (
                    period_start, period_end, sla_pct, first_response_minutes, tickets_resolved, backlog,
                    utilization_pct, mttr_minutes, notes, submitted_by, submitted_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    sla_pct = VALUES(sla_pct),
                    first_response_minutes = VALUES(first_response_minutes),
                    tickets_resolved = VALUES(tickets_resolved),
                    backlog = VALUES(backlog),
                    utilization_pct = VALUES(utilization_pct),
                    mttr_minutes = VALUES(mttr_minutes),
                    notes = VALUES(notes),
                    submitted_by = VALUES(submitted_by),
                    submitted_at = VALUES(submitted_at)',
                [
                    $start, $end, $values['SLA_COMPLIANCE'], $values['FIRST_RESPONSE'],
                    (int) $values['TICKETS_RESOLVED'], (int) $values['BACKLOG'], $values['UTILIZATION'],
                    $values['MTTR'], $notes !== '' ? $notes : null, $user['id'],
                ]
            );
            Audit::log('service.entry', 'service_snapshot', $start, 'Monday service pack ' . $start);
            Flash::set('success', 'Monday service pack saved. Scorecards and exceptions are updated.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/service');
    }
}
