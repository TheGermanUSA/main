<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Rbac;

final class KpiService
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT d.*, dep.name AS department_name, dep.code AS department_code, owner.name AS owner_name
             FROM kpi_definitions d
             LEFT JOIN departments dep ON dep.id = d.department_id
             LEFT JOIN users owner ON owner.id = d.owner_user_id
             WHERE d.id = ?',
            [$id]
        );
    }

    public static function findByCode(string $code): ?array
    {
        $row = Database::one('SELECT id FROM kpi_definitions WHERE code = ?', [strtoupper($code)]);
        return $row === null ? null : self::find((int) $row['id']);
    }

    /** @param array<string, mixed> $user */
    public static function canEnter(array $user, array $kpi): bool
    {
        if (!Rbac::can('kpi.enter', $user)) {
            return false;
        }
        $role = (string) $user['role_code'];
        if ($role === 'ceo') {
            return true;
        }
        if ($role === 'cfo') {
            return in_array($kpi['category'], ['finance', 'company'], true);
        }
        if ($role === 'coo') {
            return in_array($kpi['category'], ['service', 'people', 'company', 'customer'], true);
        }
        if ($role === 'cro') {
            return in_array($kpi['category'], ['sales', 'customer', 'company'], true);
        }
        if (in_array($role, ['department_head', 'manager'], true)) {
            return (int) $kpi['department_id'] === (int) $user['department_id'];
        }
        return false;
    }

    /** @param array<string, mixed> $user */
    public static function canManage(array $user, ?array $kpi = null): bool
    {
        if (!Rbac::can('kpi.manage', $user)) {
            return false;
        }
        if (in_array($user['role_code'], ['ceo', 'admin'], true)) {
            return true;
        }
        if ($kpi === null) {
            return true;
        }
        if ($user['role_code'] === 'department_head') {
            return (int) $kpi['department_id'] === (int) $user['department_id'];
        }
        if ($user['role_code'] === 'cfo') {
            return $kpi['category'] === 'finance';
        }
        if ($user['role_code'] === 'coo') {
            return in_array($kpi['category'], ['service', 'people', 'customer'], true);
        }
        if ($user['role_code'] === 'cro') {
            return in_array($kpi['category'], ['sales', 'customer'], true);
        }
        return false;
    }

    /** @param array<string, mixed> $user */
    public static function canView(array $user, array $kpi): bool
    {
        if (!Rbac::can('kpi.view', $user) && !Rbac::can('dashboard.view', $user)) {
            return false;
        }
        [$sql, $params] = self::scope($user);
        $params[] = (int) $kpi['id'];
        $row = Database::one("SELECT d.id FROM kpi_definitions d WHERE {$sql} AND d.id = ?", $params);
        return $row !== null;
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public static function listVisible(array $user, ?string $category = null, bool $scorecardOnly = false): array
    {
        [$scope, $params] = self::scope($user);
        $sql = 'SELECT d.*, dep.name AS department_name, owner.name AS owner_name,
                       m.id AS measurement_id, m.actual_value, m.target_value AS measured_target,
                       m.status, m.previous_value, m.period_start AS measured_start, m.period_end AS measured_end,
                       m.corrective_action, m.variance_pct, m.notes AS measurement_notes
                FROM kpi_definitions d
                LEFT JOIN departments dep ON dep.id = d.department_id
                LEFT JOIN users owner ON owner.id = d.owner_user_id
                LEFT JOIN kpi_measurements m ON m.id = (
                    SELECT m2.id FROM kpi_measurements m2
                    WHERE m2.kpi_id = d.id AND m2.is_current = 1
                    ORDER BY m2.period_end DESC, m2.id DESC
                    LIMIT 1
                )
                WHERE d.active = 1 AND ' . $scope;
        if ($category !== null) {
            $sql .= ' AND d.category = ?';
            $params[] = $category;
        }
        if ($scorecardOnly) {
            $sql .= ' AND d.show_on_company_scorecard = 1';
        }
        $sql .= ' ORDER BY d.show_on_company_scorecard DESC, d.sort_order, d.name';
        return Database::all($sql, $params);
    }

    /** @param array<string, mixed> $user @return array{0:string,1:list<mixed>} */
    public static function scope(array $user): array
    {
        $role = (string) $user['role_code'];
        if (in_array($role, ['ceo', 'admin', 'board'], true)) {
            return ['1=1', []];
        }
        if ($role === 'cfo') {
            return ['(d.category IN ("finance","company") OR d.show_on_company_scorecard = 1 OR d.department_id = ?)', [(int) $user['department_id']]];
        }
        if ($role === 'coo') {
            return ['(d.category IN ("service","people","company","customer") OR d.show_on_company_scorecard = 1)', []];
        }
        if ($role === 'cro') {
            return ['(d.category IN ("sales","customer","company") OR d.show_on_company_scorecard = 1)', []];
        }
        return ['(d.department_id = ? OR d.show_on_company_scorecard = 1)', [(int) $user['department_id']]];
    }

    /** @return list<array<string, mixed>> */
    public static function history(int $kpiId): array
    {
        return Database::all(
            'SELECT m.*, u.name AS submitted_name
             FROM kpi_measurements m
             LEFT JOIN users u ON u.id = m.submitted_by
             WHERE m.kpi_id = ?
             ORDER BY m.period_end DESC, m.id DESC',
            [$kpiId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function comments(int $kpiId): array
    {
        return Database::all(
            'SELECT c.*, u.name AS author_name
             FROM kpi_comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.kpi_id = ?
             ORDER BY c.id DESC',
            [$kpiId]
        );
    }

    public static function targetFor(array $kpi, string $start, string $end): float
    {
        $row = Database::one(
            'SELECT target_value FROM kpi_targets
             WHERE kpi_id = ? AND period_start = ? AND period_end = ?',
            [(int) $kpi['id'], $start, $end]
        );
        if ($row !== null) {
            return (float) $row['target_value'];
        }
        return (float) ($kpi['default_target'] ?? 0);
    }

    /**
     * @return array{id:int,status:string,target:float,actual:float}
     */
    public static function record(
        int $kpiId,
        string $periodStart,
        string $periodEnd,
        float $actual,
        ?string $notes,
        ?string $corrective,
        string $source,
        ?int $batchId,
        ?int $userId,
        bool $flagExceptions = true,
        bool $requireCorrective = true
    ): array {
        $kpi = self::find($kpiId);
        if ($kpi === null || (int) $kpi['active'] !== 1) {
            throw new ValidationException('That KPI is not active.');
        }
        if ($periodStart > $periodEnd) {
            throw new ValidationException('The period start must be on or before the period end.');
        }
        $actual = round($actual, 4);
        $target = self::targetFor($kpi, $periodStart, $periodEnd);
        $status = KpiMath::status(
            (string) $kpi['polarity'],
            $actual,
            $target,
            (float) $kpi['green_ratio'],
            (float) $kpi['yellow_ratio']
        );
        $corrective = $corrective !== null ? trim($corrective) : '';
        if ($requireCorrective && in_array($status, ['yellow', 'red'], true) && $corrective === '') {
            throw new ValidationException('Corrective action is required when the result is Watch or Off track.');
        }
        [$prevStart, $prevEnd] = Periods::previous((string) $kpi['frequency'], $periodStart);
        $previous = Database::one(
            'SELECT actual_value FROM kpi_measurements
             WHERE kpi_id = ? AND period_start = ? AND period_end = ? AND is_current = 1
             ORDER BY id DESC LIMIT 1',
            [$kpiId, $prevStart, $prevEnd]
        );
        $previousValue = $previous === null ? null : (float) $previous['actual_value'];
        $variance = KpiMath::variance($actual, $target);
        $notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $correctiveValue = $corrective !== '' ? $corrective : null;

        return Database::transaction(function () use (
            $kpi, $kpiId, $periodStart, $periodEnd, $actual, $previousValue, $target, $variance,
            $status, $source, $notes, $correctiveValue, $userId, $batchId, $flagExceptions
        ): array {
            Database::exec(
                'UPDATE kpi_measurements SET is_current = 0
                 WHERE kpi_id = ? AND period_start = ? AND period_end = ? AND is_current = 1',
                [$kpiId, $periodStart, $periodEnd]
            );
            $id = Database::insert(
                'INSERT INTO kpi_measurements (
                    kpi_id, period_start, period_end, actual_value, previous_value, target_value,
                    variance_value, variance_pct, status, source, is_current, notes, corrective_action,
                    submitted_by, submitted_at, import_batch_id
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW(), ?)',
                [
                    $kpiId, $periodStart, $periodEnd, $actual, $previousValue, $target,
                    round($variance['diff'], 4),
                    $variance['pct'] === null ? null : round($variance['pct'], 4),
                    $status, $source, $notes, $correctiveValue, $userId, $batchId,
                ]
            );
            Audit::log('kpi.measure', 'kpi_measurement', $id, $kpi['code'] . ' ' . $periodStart . ' ' . $status, null, [
                'kpi' => $kpi['code'],
                'actual' => $actual,
                'target' => $target,
                'status' => $status,
                'source' => $source,
            ]);
            $later = Database::one(
                'SELECT id FROM kpi_measurements
                 WHERE kpi_id = ? AND is_current = 1 AND period_end > ? LIMIT 1',
                [$kpiId, $periodEnd]
            );
            if ($flagExceptions && $later === null) {
                if (in_array($status, ['yellow', 'red'], true)) {
                    self::flagException($kpi, $status, $actual, $target, $periodStart, $periodEnd, $correctiveValue, $userId);
                } else {
                    self::resolveException($kpiId, $userId);
                }
            }
            return ['id' => $id, 'status' => $status, 'target' => $target, 'actual' => $actual];
        });
    }

    public static function recordByCode(
        string $code,
        string $periodStart,
        string $periodEnd,
        float $actual,
        ?string $notes,
        ?string $corrective,
        string $source,
        ?int $userId,
        bool $requireCorrective = true
    ): array {
        $kpi = self::findByCode($code);
        if ($kpi === null) {
            throw new ValidationException('Unknown KPI code ' . $code . '.');
        }
        return self::record(
            (int) $kpi['id'],
            $periodStart,
            $periodEnd,
            $actual,
            $notes,
            $corrective,
            $source,
            null,
            $userId,
            true,
            $requireCorrective
        );
    }

    public static function comment(int $kpiId, ?int $measurementId, int $userId, string $body): void
    {
        $body = trim($body);
        if ($body === '') {
            throw new ValidationException('Write a comment before saving.');
        }
        $id = Database::insert(
            'INSERT INTO kpi_comments (kpi_id, measurement_id, user_id, body) VALUES (?, ?, ?, ?)',
            [$kpiId, $measurementId, $userId, $body]
        );
        Audit::log('kpi.comment', 'kpi_comment', $id, 'Comment on KPI ' . $kpiId);
    }

    /** @param array<string, mixed> $user @return list<array<string, mixed>> */
    public static function needsEntry(array $user): array
    {
        $pending = [];
        foreach (self::listVisible($user) as $kpi) {
            if (!self::canEnter($user, $kpi)) {
                continue;
            }
            [$start, $end] = Periods::current((string) $kpi['frequency']);
            $existing = Database::one(
                'SELECT id FROM kpi_measurements
                 WHERE kpi_id = ? AND period_start = ? AND period_end = ? AND is_current = 1',
                [(int) $kpi['id'], $start, $end]
            );
            if ($existing === null) {
                $kpi['due_start'] = $start;
                $kpi['due_end'] = $end;
                $pending[] = $kpi;
            }
        }
        return $pending;
    }

    /** @return list<string> */
    public static function exportHeaders(): array
    {
        return ['kpi_code', 'name', 'category', 'period_start', 'period_end', 'actual', 'target', 'status', 'unit', 'corrective_action'];
    }

    /** @param array<string, mixed> $user @return list<list<string>> */
    public static function exportRows(array $user): array
    {
        $rows = [];
        foreach (self::listVisible($user) as $kpi) {
            $rows[] = [
                (string) $kpi['code'],
                (string) $kpi['name'],
                (string) $kpi['category'],
                (string) ($kpi['measured_start'] ?? ''),
                (string) ($kpi['measured_end'] ?? ''),
                $kpi['actual_value'] === null ? '' : (string) $kpi['actual_value'],
                $kpi['measured_target'] === null ? (string) ($kpi['default_target'] ?? '') : (string) $kpi['measured_target'],
                $kpi['status'] === null ? '' : Format::statusLabel((string) $kpi['status']),
                (string) $kpi['unit'],
                (string) ($kpi['corrective_action'] ?? ''),
            ];
        }
        return $rows;
    }

    public static function importCsv(string $path, ?int $sourceId, int $userId, string $originalName): int
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ValidationException('Could not read the CSV file.');
        }
        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            throw new ValidationException('The CSV file is empty.');
        }
        $map = [];
        foreach ($header as $index => $column) {
            $map[strtolower(trim((string) $column))] = $index;
        }
        foreach (['kpi_code', 'period_start', 'period_end', 'actual'] as $required) {
            if (!array_key_exists($required, $map)) {
                fclose($handle);
                throw new ValidationException('CSV header must include kpi_code, period_start, period_end, and actual.');
            }
        }
        $batchId = Database::insert(
            'INSERT INTO import_batches (source_id, filename, status, created_by) VALUES (?, ?, "pending", ?)',
            [$sourceId, $originalName, $userId]
        );
        $logs = [];
        $rowCount = 0;
        $inserted = 0;
        $errors = 0;
        $line = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($row, static fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue;
            }
            $rowCount++;
            $code = strtoupper(trim((string) ($row[$map['kpi_code']] ?? '')));
            $start = trim((string) ($row[$map['period_start']] ?? ''));
            $end = trim((string) ($row[$map['period_end']] ?? ''));
            $actualRaw = trim((string) ($row[$map['actual']] ?? ''));
            $notes = isset($map['notes']) ? trim((string) ($row[$map['notes']] ?? '')) : '';
            $corrective = isset($map['corrective_action']) ? trim((string) ($row[$map['corrective_action']] ?? '')) : '';
            try {
                if (!is_numeric($actualRaw)) {
                    throw new ValidationException('actual is not a number.');
                }
                $startDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
                $endDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);
                if (!$startDate || $startDate->format('Y-m-d') !== $start || !$endDate || $endDate->format('Y-m-d') !== $end) {
                    throw new ValidationException('dates must be YYYY-MM-DD.');
                }
                $kpi = self::findByCode($code);
                if ($kpi === null) {
                    throw new ValidationException('unknown KPI code.');
                }
                self::record(
                    (int) $kpi['id'],
                    $start,
                    $end,
                    (float) $actualRaw,
                    $notes !== '' ? $notes : null,
                    $corrective !== '' ? $corrective : null,
                    'csv',
                    $batchId,
                    $userId,
                    true,
                    true
                );
                $inserted++;
                $logs[] = "Row {$line}: imported {$code} {$start}.";
            } catch (ValidationException $e) {
                $errors++;
                $logs[] = "Row {$line}: {$code} failed — " . $e->getMessage();
            }
        }
        fclose($handle);
        $status = $errors === 0 ? 'completed' : ($inserted > 0 ? 'partial' : 'failed');
        Database::exec(
            'UPDATE import_batches SET status = ?, row_count = ?, inserted_count = ?, error_count = ?, log_text = ? WHERE id = ?',
            [$status, $rowCount, $inserted, $errors, implode("\n", $logs), $batchId]
        );
        Audit::log('import.csv', 'import_batch', $batchId, "CSV import {$originalName}: {$inserted} saved, {$errors} errors");
        return $batchId;
    }

    /** @param array<string, mixed> $kpi */
    private static function flagException(
        array $kpi,
        string $status,
        float $actual,
        float $target,
        string $start,
        string $end,
        ?string $corrective,
        ?int $userId
    ): void {
        $label = Format::statusLabel($status);
        $title = 'KPI ' . ($status === 'red' ? 'off track' : 'on watch') . ': ' . $kpi['name'];
        $description = sprintf(
            '%s is %s for %s to %s. Actual %s versus target %s.',
            $kpi['name'],
            $label,
            $start,
            $end,
            Format::measure($actual, (string) $kpi['unit']),
            Format::measure($target, (string) $kpi['unit'])
        );
        if ($corrective) {
            $description .= ' Corrective action: ' . $corrective;
        }
        $existing = Database::one(
            "SELECT id FROM issues WHERE kpi_id = ? AND status IN ('open','discussing') ORDER BY id DESC LIMIT 1",
            [(int) $kpi['id']]
        );
        if ($existing !== null) {
            Database::exec(
                'UPDATE issues SET title = ?, description = ?, priority = ?, updated_at = NOW() WHERE id = ?',
                [$title, $description, $status === 'red' ? 'high' : 'medium', $existing['id']]
            );
            $issueId = (int) $existing['id'];
        } else {
            $issueId = Database::insert(
                'INSERT INTO issues (title, description, department_id, kpi_id, owner_user_id, priority, status, identified_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, "open", CURDATE(), ?)',
                [
                    $title,
                    $description,
                    $kpi['department_id'],
                    $kpi['id'],
                    $kpi['owner_user_id'],
                    $status === 'red' ? 'high' : 'medium',
                    $userId,
                ]
            );
            Audit::log('issue.flag', 'issue', $issueId, $title);
        }
        MeetingService::attachIssueToOpenMeetings($issueId);
    }

    private static function resolveException(int $kpiId, ?int $userId): void
    {
        $open = Database::all(
            "SELECT id, title FROM issues WHERE kpi_id = ? AND status IN ('open','discussing')",
            [$kpiId]
        );
        foreach ($open as $issue) {
            Database::exec(
                'UPDATE issues SET status = "solved", solution = ?, solved_at = NOW() WHERE id = ?',
                ['Latest measurement is Good.', $issue['id']]
            );
            Audit::log('issue.solve', 'issue', $issue['id'], 'Cleared KPI exception ' . $issue['title'], null, ['by' => $userId]);
        }
    }
}
