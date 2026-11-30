<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Rbac;
use App\Domain\Access;
use App\Domain\Format;
use App\Domain\KpiService;
use App\Domain\Periods;

final class DashboardController extends Controller
{
    /** @param array<string, mixed> $params */
    public function home(array $params = []): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        if (!Rbac::can('dashboard.view')) {
            redirect(Rbac::homePath($user));
        }
        $role = (string) $user['role_code'];
        if (in_array($role, ['department_head', 'manager'], true)) {
            $this->department($user);
            return;
        }
        $this->company($user);
    }

    /** @param array<string, mixed> $user */
    private function company(array $user): void
    {
        $finance = $this->financeTotals();
        $scorecard = KpiService::listVisible($user, null, true);
        $nrr = $this->kpiByCode($scorecard, 'NRR') ?? $this->oneKpi('NRR');
        $retention = $this->kpiByCode($scorecard, 'RETENTION') ?? $this->oneKpi('RETENTION');
        $growth = $this->kpiByCode($scorecard, 'REV_GROWTH');
        $rocks = Database::all(
            'SELECT r.*, u.name AS owner_name
             FROM quarterly_rocks r
             LEFT JOIN users u ON u.id = r.owner_user_id
             WHERE r.company_level = 1
             ORDER BY r.id'
        );
        $months = Database::all(
            "SELECT period_start, actual_amount, budget_amount
             FROM financial_entries WHERE line_code = 'revenue' ORDER BY period_start"
        );
        $meeting = Database::one(
            "SELECT id, title, scheduled_at, status FROM meetings
             WHERE status IN ('scheduled','in_progress') ORDER BY scheduled_at LIMIT 1"
        );
        $this->render('dashboard/company', [
            'title' => 'Executive Dashboard',
            'finance' => $finance,
            'scorecard' => $scorecard,
            'nrr' => $nrr,
            'retention' => $retention,
            'growthStatus' => $growth['status'] ?? 'yellow',
            'rocks' => $rocks,
            'meeting' => $meeting,
            'revenueChart' => $this->revenueChart($months),
            'statusChart' => $this->statusChart($scorecard),
            'readOnly' => !Rbac::can('kpi.enter'),
        ]);
    }

    /** @param array<string, mixed> $user */
    private function department(array $user): void
    {
        $kpis = array_values(array_filter(
            KpiService::listVisible($user),
            static fn (array $kpi): bool => (int) $kpi['department_id'] === (int) $user['department_id']
        ));
        [$rockSql, $rockParams] = Access::rockScope($user);
        $rocks = Database::all(
            "SELECT r.*, u.name AS owner_name FROM quarterly_rocks r
             LEFT JOIN users u ON u.id = r.owner_user_id
             WHERE {$rockSql} AND (r.department_id = ? OR r.owner_user_id = ?)
             ORDER BY r.company_level DESC, r.id",
            array_merge($rockParams, [(int) $user['department_id'], (int) $user['id']])
        );
        [$issueSql, $issueParams] = Access::issueScope($user);
        $issues = Database::all(
            "SELECT i.*, u.name AS owner_name FROM issues i
             LEFT JOIN users u ON u.id = i.owner_user_id
             WHERE {$issueSql} AND i.status IN ('open','discussing')
             ORDER BY FIELD(i.priority, 'high','medium','low'), i.id DESC
             LIMIT 8",
            $issueParams
        );
        $this->render('dashboard/department', [
            'title' => ($user['department_name'] ?? 'Department') . ' dashboard',
            'kpis' => $kpis,
            'rocks' => $rocks,
            'issues' => $issues,
            'pending' => KpiService::needsEntry($user),
        ]);
    }

    /** @return array<string, float|null> */
    private function financeTotals(): array
    {
        $row = Database::one(
            "SELECT
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN actual_amount END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN line_code = 'revenue' THEN prior_amount END), 0) AS revenue_prior,
                COALESCE(SUM(CASE WHEN line_code = 'ebitda' THEN actual_amount END), 0) AS ebitda,
                COALESCE(SUM(CASE WHEN line_code = 'ebitda' THEN budget_amount END), 0) AS ebitda_budget,
                COALESCE(SUM(CASE WHEN line_code = 'operating_cash' THEN actual_amount END), 0) AS operating_cash
             FROM financial_entries"
        ) ?? [];
        $ar = Database::one("SELECT actual_amount FROM financial_entries WHERE line_code = 'ar_balance' ORDER BY period_end DESC LIMIT 1");
        $cash = Database::one("SELECT actual_amount FROM financial_entries WHERE line_code = 'cash_balance' ORDER BY period_end DESC LIMIT 1");
        $revenue = (float) ($row['revenue'] ?? 0);
        $prior = (float) ($row['revenue_prior'] ?? 0);
        $ebitda = (float) ($row['ebitda'] ?? 0);
        $ebitdaBudget = (float) ($row['ebitda_budget'] ?? 0);
        return [
            'revenue' => $revenue,
            'revenue_growth' => $prior > 0 ? (($revenue - $prior) / $prior) * 100 : null,
            'ebitda' => $ebitda,
            'ebitda_vs_budget' => $ebitdaBudget > 0 ? (($ebitda - $ebitdaBudget) / $ebitdaBudget) * 100 : null,
            'margin' => $revenue > 0 ? ($ebitda / $revenue) * 100 : null,
            'operating_cash' => (float) ($row['operating_cash'] ?? 0),
            'ar' => $ar === null ? null : (float) $ar['actual_amount'],
            'cash' => $cash === null ? null : (float) $cash['actual_amount'],
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function kpiByCode(array $rows, string $code): ?array
    {
        foreach ($rows as $row) {
            if ($row['code'] === $code) {
                return $row;
            }
        }
        return null;
    }

    private function oneKpi(string $code): ?array
    {
        $kpi = KpiService::findByCode($code);
        if ($kpi === null) {
            return null;
        }
        $rows = Database::all(
            'SELECT d.*, m.actual_value, m.status, m.target_value AS measured_target
             FROM kpi_definitions d
             LEFT JOIN kpi_measurements m ON m.id = (
                SELECT m2.id FROM kpi_measurements m2
                WHERE m2.kpi_id = d.id AND m2.is_current = 1
                ORDER BY m2.period_end DESC, m2.id DESC LIMIT 1
             )
             WHERE d.code = ?',
            [$code]
        );
        return $rows[0] ?? null;
    }

    /** @param list<array<string, mixed>> $months */
    private function revenueChart(array $months): array
    {
        $labels = [];
        $actual = [];
        $budget = [];
        foreach ($months as $month) {
            $labels[] = (new \DateTimeImmutable((string) $month['period_start']))->format('M');
            $actual[] = round((float) $month['actual_amount'] / 1000000, 2);
            $budget[] = round((float) $month['budget_amount'] / 1000000, 2);
        }
        return [
            'type' => 'line',
            'data' => [
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => 'Revenue ($M)',
                        'data' => $actual,
                        'borderColor' => '#1A2B3C',
                        'backgroundColor' => '#1A2B3C',
                        'tension' => 0.25,
                    ],
                    [
                        'label' => 'Budget ($M)',
                        'data' => $budget,
                        'borderColor' => '#8AA0B2',
                        'backgroundColor' => '#8AA0B2',
                        'borderDash' => [4, 4],
                        'tension' => 0.25,
                    ],
                ],
            ],
            'options' => [
                'plugins' => ['legend' => ['position' => 'bottom']],
                'scales' => ['y' => ['grace' => '8%']],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $scorecard */
    private function statusChart(array $scorecard): array
    {
        $counts = ['green' => 0, 'yellow' => 0, 'red' => 0];
        foreach ($scorecard as $row) {
            $status = (string) ($row['status'] ?? '');
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }
        return [
            'type' => 'doughnut',
            'data' => [
                'labels' => [Format::statusLabel('green'), Format::statusLabel('yellow'), Format::statusLabel('red')],
                'datasets' => [[
                    'data' => [$counts['green'], $counts['yellow'], $counts['red']],
                    'backgroundColor' => ['#1E7A46', '#C59212', '#A12C2C'],
                ]],
            ],
            'options' => ['plugins' => ['legend' => ['position' => 'bottom']]],
        ];
    }
}
