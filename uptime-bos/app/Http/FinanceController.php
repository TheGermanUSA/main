<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Domain\Format;
use App\Domain\KpiMath;
use App\Domain\KpiService;
use App\Domain\Periods;
use App\Domain\ValidationException;

final class FinanceController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('finance.view');
        $entries = Database::all(
            'SELECT * FROM financial_entries ORDER BY period_start, line_code'
        );
        $totals = Database::one(
            "SELECT
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN actual_amount END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN prior_amount END), 0) AS revenue_prior,
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN budget_amount END), 0) AS revenue_budget,
                COALESCE(SUM(CASE WHEN line_code = 'ebitda' THEN actual_amount END), 0) AS ebitda,
                COALESCE(SUM(CASE WHEN line_code = 'ebitda' THEN budget_amount END), 0) AS ebitda_budget,
                COALESCE(SUM(CASE WHEN line_code = 'operating_cash' THEN actual_amount END), 0) AS operating_cash
             FROM financial_entries"
        );
        $user = Auth::user();
        $this->render('finance/index', [
            'title' => 'Financial Management',
            'entries' => $entries,
            'totals' => $totals,
            'kpis' => KpiService::listVisible($user, 'finance'),
            'canEdit' => \App\Core\Rbac::can('finance.edit'),
            'periodStart' => Periods::current('monthly')[0],
            'periodEnd' => Periods::current('monthly')[1],
        ]);
    }

    /** @param array<string, mixed> $params */
    public function save(array $params = []): void
    {
        Auth::require('finance.edit');
        $user = Auth::user();
        $start = post_date('period_start');
        $end = post_date('period_end');
        $code = post_string('line_code');
        $actual = post_float('actual_amount');
        $allowed = [
            'revenue' => 'Revenue',
            'ebitda' => 'Adjusted EBITDA',
            'operating_cash' => 'Operating cash flow',
            'ar_balance' => 'Accounts receivable',
            'cash_balance' => 'Cash balance',
        ];
        try {
            if ($start === null || $end === null || $actual === null || !isset($allowed[$code])) {
                throw new ValidationException('Period, line, and amount are required.');
            }
            if ($start > $end) {
                throw new ValidationException('Period start must be on or before period end.');
            }
            $budget = post_float('budget_amount');
            $prior = post_float('prior_amount');
            $notes = post_string('notes');
            Database::transaction(function () use ($start, $end, $code, $allowed, $actual, $budget, $prior, $notes, $user): void {
                Database::exec(
                    'INSERT INTO financial_entries (period_start, period_end, line_code, line_name, actual_amount, budget_amount, prior_amount, notes, updated_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        actual_amount = VALUES(actual_amount),
                        budget_amount = VALUES(budget_amount),
                        prior_amount = VALUES(prior_amount),
                        notes = VALUES(notes),
                        updated_by = VALUES(updated_by)',
                    [$start, $end, $code, $allowed[$code], $actual, $budget, $prior, $notes !== '' ? $notes : null, $user['id']]
                );
                if (in_array($code, ['revenue', 'ebitda'], true)) {
                    $this->syncScorecard((int) $user['id'], $notes);
                }
                Audit::log('finance.save', 'financial_entry', $code . ':' . $start, $allowed[$code] . ' updated', null, [
                    'actual' => $actual,
                    'budget' => $budget,
                    'prior' => $prior,
                ]);
            });
            Flash::set('success', $allowed[$code] . ' saved for ' . $start . '.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/finance');
    }

    private function syncScorecard(int $userId, string $notes): void
    {
        $sums = Database::one(
            "SELECT
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN actual_amount END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN prior_amount END), 0) AS revenue_prior,
                COALESCE(SUM(CASE WHEN line_code = 'ebitda' THEN actual_amount END), 0) AS ebitda
             FROM financial_entries"
        );
        if ($sums === null) {
            return;
        }
        $revenue = (float) $sums['revenue'];
        $prior = (float) $sums['revenue_prior'];
        $ebitda = (float) $sums['ebitda'];
        if ($prior > 0) {
            $this->pushKpi('REV_GROWTH', (($revenue - $prior) / $prior) * 100, $notes, $userId);
        }
        if ($revenue > 0) {
            $this->pushKpi('EBITDA_MARGIN', ($ebitda / $revenue) * 100, $notes, $userId);
        }
    }

    private function pushKpi(string $code, float $actual, string $notes, int $userId): void
    {
        $kpi = KpiService::findByCode($code);
        if ($kpi === null) {
            return;
        }
        [$start, $end] = Periods::current((string) $kpi['frequency']);
        $target = KpiService::targetFor($kpi, $start, $end);
        $status = KpiMath::status((string) $kpi['polarity'], $actual, $target, (float) $kpi['green_ratio'], (float) $kpi['yellow_ratio']);
        if (in_array($status, ['yellow', 'red'], true) && trim($notes) === '') {
            throw new ValidationException(
                Format::statusLabel($status) . ' on ' . $kpi['name'] . '. Add a note; it is stored as the corrective action.'
            );
        }
        KpiService::record(
            (int) $kpi['id'],
            $start,
            $end,
            round($actual, 4),
            'Synced from the financial close.',
            trim($notes) !== '' ? trim($notes) : null,
            'manual',
            null,
            $userId
        );
    }
}
