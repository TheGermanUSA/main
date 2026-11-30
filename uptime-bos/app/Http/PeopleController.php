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

final class PeopleController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('people.view');
        [$start, $end] = Periods::current('monthly');
        $this->render('people/index', [
            'title' => 'People Management',
            'kpis' => KpiService::listVisible(Auth::user(), 'people'),
            'snapshots' => Database::all('SELECT * FROM people_snapshots ORDER BY period_end DESC LIMIT 8'),
            'canEdit' => Rbac::can('people.edit'),
            'periodStart' => $start,
            'periodEnd' => $end,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function entry(array $params = []): void
    {
        Auth::require('people.edit');
        $user = Auth::user();
        $start = post_date('period_start');
        $end = post_date('period_end');
        $headcount = post_int('headcount');
        $turnover = post_float('turnover_pct');
        $openReqs = post_int('open_reqs');
        $timeToFill = post_float('time_to_fill_days');
        $notes = post_string('notes');
        try {
            if ($start === null || $end === null || $headcount === null || $turnover === null || $openReqs === null) {
                throw new ValidationException('Period, headcount, turnover, and open requisitions are required.');
            }
            $metrics = [
                'HEADCOUNT' => (float) $headcount,
                'TURNOVER' => $turnover,
                'OPEN_REQS' => (float) $openReqs,
            ];
            if ($timeToFill !== null) {
                $metrics['TIME_TO_FILL'] = $timeToFill;
            }
            $prepared = [];
            foreach ($metrics as $code => $actual) {
                $kpi = KpiService::findByCode($code);
                if ($kpi === null || !KpiService::canEnter($user, $kpi)) {
                    throw new ValidationException('You cannot enter ' . $code . '.');
                }
                $target = KpiService::targetFor($kpi, $start, $end);
                $status = KpiMath::status((string) $kpi['polarity'], $actual, $target, (float) $kpi['green_ratio'], (float) $kpi['yellow_ratio']);
                if (in_array($status, ['yellow', 'red'], true) && $notes === '') {
                    throw new ValidationException(Format::statusLabel($status) . ' on ' . $kpi['name'] . '. Add a corrective note.');
                }
                $prepared[] = [$kpi, $actual];
            }
            foreach ($prepared as [$kpi, $actual]) {
                KpiService::record(
                    (int) $kpi['id'],
                    $start,
                    $end,
                    $actual,
                    'People snapshot.',
                    $notes !== '' ? $notes : null,
                    'manual',
                    null,
                    (int) $user['id']
                );
            }
            Database::exec(
                'INSERT INTO people_snapshots (
                    period_start, period_end, headcount, hires, terminations, open_reqs, turnover_pct, time_to_fill_days, notes, submitted_by, submitted_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    headcount = VALUES(headcount), hires = VALUES(hires), terminations = VALUES(terminations),
                    open_reqs = VALUES(open_reqs), turnover_pct = VALUES(turnover_pct),
                    time_to_fill_days = VALUES(time_to_fill_days), notes = VALUES(notes),
                    submitted_by = VALUES(submitted_by), submitted_at = VALUES(submitted_at)',
                [
                    $start, $end, $headcount, post_int('hires') ?? 0, post_int('terminations') ?? 0, $openReqs,
                    $turnover, $timeToFill, $notes !== '' ? $notes : null, $user['id'],
                ]
            );
            Audit::log('people.entry', 'people_snapshot', $start, 'People snapshot ' . $start);
            Flash::set('success', 'People snapshot saved.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/people');
    }
}
