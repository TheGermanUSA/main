<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Domain\Access;
use App\Domain\Format;
use App\Domain\KpiService;
use App\Domain\Periods;
use App\Domain\ValidationException;
use App\Domain\Xlsx;

final class KpiController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('kpi.view');
        $user = Auth::user();
        $category = post_string('category');
        if ($category === '' && isset($_GET['category'])) {
            $category = trim((string) $_GET['category']);
        }
        $allowed = ['finance', 'sales', 'customer', 'service', 'people', 'company'];
        $filter = in_array($category, $allowed, true) ? $category : null;
        $this->render('kpis/index', [
            'title' => 'KPI Scorecards',
            'kpis' => KpiService::listVisible($user, $filter),
            'category' => $filter,
            'canManage' => KpiService::canManage($user),
            'pending' => KpiService::needsEntry($user),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function createForm(array $params = []): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        if (!KpiService::canManage($user)) {
            Http::abort(403, 'You cannot define KPIs.');
        }
        $this->render('kpis/form', [
            'title' => 'New KPI',
            'departments' => Access::departments(),
            'owners' => Access::users(),
            'kpi' => null,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function store(array $params = []): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        if (!KpiService::canManage($user)) {
            Http::abort(403, 'You cannot define KPIs.');
        }
        try {
            $id = $this->saveDefinition(null, $user);
            Flash::set('success', 'KPI definition saved.');
            redirect('/kpis/' . $id);
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
            redirect('/kpis/new');
        }
    }

    /** @param array<string, mixed> $params */
    public function show(array $params): void
    {
        Auth::require('kpi.view');
        $user = Auth::user();
        $kpi = $this->visibleKpi((int) $params['id'], $user);
        [$start, $end] = Periods::current((string) $kpi['frequency']);
        $chartRows = array_reverse(array_values(array_filter(
            KpiService::history((int) $kpi['id']),
            static fn (array $row): bool => (int) $row['is_current'] === 1
        )));
        $this->render('kpis/show', [
            'title' => $kpi['name'],
            'kpi' => $kpi,
            'history' => KpiService::history((int) $kpi['id']),
            'comments' => KpiService::comments((int) $kpi['id']),
            'canEnter' => KpiService::canEnter($user, $kpi),
            'canManage' => KpiService::canManage($user, $kpi),
            'periodStart' => $start,
            'periodEnd' => $end,
            'chart' => $this->historyChart($kpi, $chartRows),
        ]);
    }

    /** @param array<string, mixed> $params */
    public function measure(array $params): void
    {
        Auth::require('kpi.enter');
        $user = Auth::user();
        $kpi = $this->visibleKpi((int) $params['id'], $user);
        if (!KpiService::canEnter($user, $kpi)) {
            Http::abort(403, 'You cannot enter this KPI.');
        }
        $start = post_date('period_start');
        $end = post_date('period_end');
        $actual = post_float('actual');
        try {
            if ($start === null || $end === null || $actual === null) {
                throw new ValidationException('Period start, period end, and a numeric actual are required.');
            }
            $targetRaw = post_float('target_value');
            if ($targetRaw !== null) {
                Database::exec(
                    'INSERT INTO kpi_targets (kpi_id, period_start, period_end, target_value, created_by)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE target_value = VALUES(target_value)',
                    [$kpi['id'], $start, $end, $targetRaw, $user['id']]
                );
            }
            $result = KpiService::record(
                (int) $kpi['id'],
                $start,
                $end,
                $actual,
                post_string('notes') !== '' ? post_string('notes') : null,
                post_string('corrective_action') !== '' ? post_string('corrective_action') : null,
                'manual',
                null,
                (int) $user['id']
            );
            Flash::set('success', 'Saved. Status is ' . Format::statusLabel($result['status']) . '.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/kpis/' . $kpi['id']);
    }

    /** @param array<string, mixed> $params */
    public function comment(array $params): void
    {
        Auth::require('kpi.view');
        $user = Auth::user();
        if ((int) $user['is_read_only'] === 1) {
            Http::abort(403, 'Board access is read only.');
        }
        $kpi = $this->visibleKpi((int) $params['id'], $user);
        try {
            KpiService::comment((int) $kpi['id'], post_int('measurement_id'), (int) $user['id'], post_string('body'));
            Flash::set('success', 'Comment added.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/kpis/' . $kpi['id']);
    }

    /** @param array<string, mixed> $params */
    public function deactivate(array $params): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $kpi = $this->visibleKpi((int) $params['id'], $user);
        if (!KpiService::canManage($user, $kpi)) {
            Http::abort(403, 'You cannot change this KPI.');
        }
        Database::exec('UPDATE kpi_definitions SET active = 0 WHERE id = ?', [$kpi['id']]);
        \App\Core\Audit::log('kpi.deactivate', 'kpi_definition', $kpi['id'], 'Deactivated ' . $kpi['code']);
        Flash::set('success', 'KPI deactivated. History is kept.');
        redirect('/kpis');
    }

    /** @param array<string, mixed> $params */
    public function exportCsv(array $params = []): void
    {
        Auth::require('kpi.view');
        $rows = KpiService::exportRows(Auth::user());
        $lines = [implode(',', KpiService::exportHeaders())];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($value) => $this->csvCell((string) $value), $row));
        }
        Xlsx::download('uptime-scorecard.csv', 'text/csv; charset=utf-8', implode("\n", $lines) . "\n");
    }

    /** @param array<string, mixed> $params */
    public function exportXlsx(array $params = []): void
    {
        Auth::require('kpi.view');
        $binary = Xlsx::spreadsheet('Scorecard', KpiService::exportHeaders(), KpiService::exportRows(Auth::user()));
        Xlsx::download(
            'uptime-scorecard.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $binary
        );
    }

    /** @param array<string, mixed> $user */
    private function visibleKpi(int $id, array $user): array
    {
        $kpi = KpiService::find($id);
        if ($kpi === null || !KpiService::canView($user, $kpi)) {
            Http::abort(404, 'KPI not found.');
        }
        return $kpi;
    }

    /** @param array<string, mixed> $user */
    private function saveDefinition(?int $id, array $user): int
    {
        $code = strtoupper(post_string('code'));
        $name = post_string('name');
        $category = post_string('category');
        $frequency = post_string('frequency');
        $unit = post_string('unit');
        $polarity = post_string('polarity');
        $green = post_float('green_ratio');
        $yellow = post_float('yellow_ratio');
        $target = post_float('default_target');
        $departmentId = post_int('department_id');
        $ownerId = post_int('owner_user_id');
        $categories = ['finance', 'sales', 'customer', 'service', 'people', 'company'];
        if (!preg_match('/^[A-Z][A-Z0-9_]{1,62}$/', $code)) {
            throw new ValidationException('Code must be uppercase letters, numbers, and underscores.');
        }
        if ($name === '' || !in_array($category, $categories, true)) {
            throw new ValidationException('Name and category are required.');
        }
        if (!in_array($frequency, ['weekly', 'monthly', 'quarterly'], true) || !in_array($unit, ['dollars', 'percent', 'count', 'days', 'minutes'], true)) {
            throw new ValidationException('Frequency or unit is not valid.');
        }
        if (!in_array($polarity, ['higher_better', 'lower_better'], true) || $green === null || $yellow === null || $target === null) {
            throw new ValidationException('Polarity, thresholds, and a default target are required.');
        }
        if ($polarity === 'higher_better' && $green < $yellow) {
            throw new ValidationException('For higher-is-better, the Good threshold must be above the Watch threshold.');
        }
        if ($polarity === 'lower_better' && $green > $yellow) {
            throw new ValidationException('For lower-is-better, the Good threshold must be below the Watch threshold.');
        }
        if ($user['role_code'] === 'department_head' && (int) $departmentId !== (int) $user['department_id']) {
            throw new ValidationException('Department heads can define KPIs only for their own department.');
        }
        $scorecard = isset($_POST['show_on_company_scorecard']) && in_array($user['role_code'], ['ceo', 'admin'], true) ? 1 : 0;
        $sort = post_int('sort_order') ?? 100;
        $existing = Database::one('SELECT id FROM kpi_definitions WHERE code = ?', [$code]);
        if ($existing !== null) {
            throw new ValidationException('That KPI code already exists.');
        }
        $newId = Database::insert(
            'INSERT INTO kpi_definitions (
                code, name, description, department_id, category, owner_user_id, frequency, unit, polarity,
                green_ratio, yellow_ratio, default_target, show_on_company_scorecard, sort_order
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $code, $name, post_string('description') !== '' ? post_string('description') : null,
                $departmentId, $category, $ownerId, $frequency, $unit, $polarity,
                $green, $yellow, $target, $scorecard, $sort,
            ]
        );
        \App\Core\Audit::log('kpi.create', 'kpi_definition', $newId, 'Created ' . $code);
        return $newId;
    }

    /** @param array<string, mixed> $kpi @param list<array<string, mixed>> $rows */
    private function historyChart(array $kpi, array $rows): array
    {
        $labels = [];
        $actual = [];
        $target = [];
        foreach ($rows as $row) {
            $labels[] = Periods::label((string) $row['period_start'], (string) $row['period_end']);
            $actual[] = (float) $row['actual_value'];
            $target[] = (float) $row['target_value'];
        }
        return [
            'type' => 'line',
            'data' => [
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Actual', 'data' => $actual, 'borderColor' => '#1A2B3C', 'tension' => 0.25],
                    ['label' => 'Target', 'data' => $target, 'borderColor' => '#8AA0B2', 'borderDash' => [4, 4], 'tension' => 0.25],
                ],
            ],
            'options' => ['plugins' => ['legend' => ['position' => 'bottom']]],
        ];
    }

    private function csvCell(string $value): string
    {
        $value = Xlsx::csvSafe($value);
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
