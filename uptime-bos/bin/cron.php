#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Domain\Periods;

$started = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
$runId = Database::insert(
    'INSERT INTO cron_runs (started_at, status, message) VALUES (?, "running", NULL)',
    [$started]
);

$notified = 0;
$kpis = Database::all(
    'SELECT d.*, owner.id AS owner_id
     FROM kpi_definitions d
     LEFT JOIN users owner ON owner.id = d.owner_user_id
     WHERE d.active = 1'
);

foreach ($kpis as $kpi) {
    [$currentStart] = Periods::current((string) $kpi['frequency']);
    [$start, $end] = Periods::previous((string) $kpi['frequency'], $currentStart);
    $existing = Database::one(
        'SELECT id FROM kpi_measurements
         WHERE kpi_id = ? AND period_start = ? AND period_end = ? AND is_current = 1',
        [$kpi['id'], $start, $end]
    );
    if ($existing !== null || $kpi['owner_id'] === null) {
        continue;
    }
    $key = $kpi['owner_id'] . ':missing:' . $kpi['id'] . ':' . $start;
    $inserted = Database::exec(
        'INSERT IGNORE INTO notifications (user_id, kind, message, link_path, dedupe_key)
         VALUES (?, "kpi_missing", ?, ?, ?)',
        [
            $kpi['owner_id'],
            $kpi['name'] . ' has no actual for ' . $start . ' to ' . $end . '.',
            '/kpis/' . $kpi['id'],
            $key,
        ]
    );
    $notified += $inserted > 0 ? 1 : 0;
}

$message = $notified . ' missing-period notifications';
Database::exec(
    'UPDATE cron_runs SET finished_at = NOW(), status = "ok", message = ? WHERE id = ?',
    [$message, $runId]
);
echo $message . "\n";
