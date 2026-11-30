#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Database;
use App\Domain\KpiMath;
use App\Domain\KpiService;

$force = in_array('--force', $argv, true);
$password = getenv('DEMO_PASSWORD');
if (!is_string($password) || strlen($password) < 10) {
    fwrite(STDERR, "Set DEMO_PASSWORD to the demo password documented in the README (at least 10 characters), then rerun.\n");
    exit(1);
}

$existing = Database::one('SELECT COUNT(*) AS n FROM users');
if ($existing && (int) $existing['n'] > 0 && !$force) {
    echo "Database already has users. Re-run with --force to replace sample data.\n";
    exit(0);
}

Audit::$enabled = false;
$hash = password_hash($password, PASSWORD_DEFAULT);

if ($force) {
    $pdo = Database::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'meeting_scorecards', 'meeting_issues', 'meeting_todos', 'meeting_attendees', 'meetings',
        'kpi_comments', 'kpi_measurements', 'kpi_targets', 'kpi_definitions',
        'rock_milestones', 'quarterly_rocks', 'todos', 'issues',
        'integration_milestones', 'acquisitions', 'service_snapshots', 'people_snapshots',
        'financial_entries', 'sales_pipeline', 'customers', 'accountability_chart',
        'strategic_goals', 'company_values', 'sops', 'import_batches', 'integration_sources',
        'notifications', 'audit_log', 'cron_runs', 'user_mfa_recovery_codes', 'user_mfa',
        'users', 'roles', 'departments', 'settings',
    ] as $table) {
        $pdo->exec('TRUNCATE TABLE ' . $table);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

$roleIds = [];
foreach ([
    ['ceo', 'CEO', 'Full company access', 0],
    ['cfo', 'CFO', 'Financials and executive reporting', 0],
    ['coo', 'COO', 'Operations and company scorecards', 0],
    ['cro', 'CRO', 'Sales, pipeline, and customer growth', 0],
    ['department_head', 'Department head', 'Department dashboard and data entry', 0],
    ['manager', 'Manager', 'Team KPIs and data entry', 0],
    ['employee', 'Employee', 'Assigned to-dos and relevant goals', 0],
    ['board', 'Board member', 'Read-only board reporting', 1],
    ['admin', 'System administrator', 'Configuration and user management', 0],
] as [$code, $name, $description, $readOnly]) {
    $roleIds[$code] = Database::insert(
        'INSERT INTO roles (code, name, description, is_read_only) VALUES (?, ?, ?, ?)',
        [$code, $name, $description, $readOnly]
    );
}

$departmentIds = [];
foreach ([
    ['executive', 'Executive'],
    ['finance', 'Finance'],
    ['sales', 'Sales'],
    ['marketing', 'Marketing'],
    ['customer_success', 'Customer Success'],
    ['service', 'Service Operations'],
    ['people', 'People'],
    ['corpdev', 'Corporate Development'],
    ['strategy', 'Strategy'],
] as [$code, $name]) {
    $departmentIds[$code] = Database::insert('INSERT INTO departments (code, name) VALUES (?, ?)', [$code, $name]);
}

$userIds = [];
$users = [
    ['ceo@uptimeusa.example', 'Alexandra Chen', 'ceo', 'executive', 'Chief Executive Officer'],
    ['cfo@uptimeusa.example', 'Marcus Hale', 'cfo', 'finance', 'Chief Financial Officer'],
    ['coo@uptimeusa.example', 'Priya Shah', 'coo', 'service', 'Chief Operating Officer'],
    ['cro@uptimeusa.example', 'Jordan Ellis', 'cro', 'sales', 'Chief Revenue Officer'],
    ['svc.head@uptimeusa.example', 'Dana Brooks', 'department_head', 'service', 'Director of Service'],
    ['sales.head@uptimeusa.example', 'Chris Nguyen', 'department_head', 'sales', 'VP of Sales'],
    ['cs.head@uptimeusa.example', 'Riley Morgan', 'department_head', 'customer_success', 'Director of Customer Success'],
    ['people.head@uptimeusa.example', 'Samira Patel', 'department_head', 'people', 'VP of People'],
    ['fin.head@uptimeusa.example', 'Owen Clarke', 'department_head', 'finance', 'Controller'],
    ['corp.head@uptimeusa.example', 'Elena Vasquez', 'department_head', 'corpdev', 'VP of Corporate Development'],
    ['svc.mgr@uptimeusa.example', 'Taylor Quinn', 'manager', 'service', 'Service Desk Manager'],
    ['sales.mgr@uptimeusa.example', 'Avery Kim', 'manager', 'sales', 'Sales Manager'],
    ['employee@uptimeusa.example', 'Jamie Ortiz', 'employee', 'service', 'Service Technician'],
    ['board@uptimeusa.example', 'Helen Wright', 'board', 'executive', 'Board Member'],
    ['admin@uptimeusa.example', 'System Administrator', 'admin', 'executive', 'System Administrator'],
];
foreach ($users as [$email, $name, $role, $department, $title]) {
    $userIds[$email] = Database::insert(
        'INSERT INTO users (email, password_hash, name, role_id, department_id, title, active) VALUES (?, ?, ?, ?, ?, ?, 1)',
        [$email, $hash, $name, $roleIds[$role], $departmentIds[$department], $title]
    );
}

Database::exec("INSERT INTO settings (skey, svalue) VALUES ('sample_data', '1'), ('company_name', 'Uptime USA')");

$months = [];
for ($month = 6; $month <= 11; $month++) {
    $start = sprintf('2026-%02d-01', $month);
    $end = (new DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
    $months[] = [$start, $end];
}
$weeks = [
    ['2026-10-05', '2026-10-11'],
    ['2026-10-12', '2026-10-18'],
    ['2026-10-19', '2026-10-25'],
    ['2026-10-26', '2026-11-01'],
    ['2026-11-02', '2026-11-08'],
    ['2026-11-09', '2026-11-15'],
    ['2026-11-16', '2026-11-22'],
    ['2026-11-23', '2026-11-29'],
];

$series = static function (array $periods, array $values): array {
    $rows = [];
    foreach ($values as $index => $value) {
        $rows[] = [$periods[$index][0], $periods[$index][1], $value];
    }
    return $rows;
};

$kpis = [
    kpi('REV_GROWTH', 'Revenue growth', 'Year-to-date revenue growth versus the prior year.', 'finance', 'finance', 'cfo@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.95, 0.65, 12, 1, 1, $series($months, [6.1, 6.8, 7.2, 7.6, 8.0, 8.4])),
    kpi('EBITDA_MARGIN', 'EBITDA margin', 'Adjusted EBITDA as a percent of revenue.', 'finance', 'finance', 'cfo@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.97, 0.90, 18, 1, 2, $series($months, [16.1, 16.3, 16.4, 16.6, 16.8, 16.9])),
    kpi('NEW_MRR', 'New MRR', 'New monthly recurring revenue booked in the period.', 'sales', 'sales', 'cro@uptimeusa.example', 'monthly', 'dollars', 'higher_better', 0.95, 0.80, 100000, 1, 3, $series($months, [86000, 91000, 96000, 104000, 108000, 112000])),
    kpi('SLA_COMPLIANCE', 'SLA compliance', 'Percent of tickets resolved inside the contracted SLA.', 'service', 'service', 'coo@uptimeusa.example', 'weekly', 'percent', 'higher_better', 1.0, 0.97, 95, 1, 4, $series($weeks, [94.4, 95.1, 95.6, 96.0, 96.4, 96.8, 97.0, 97.2])),
    kpi('TURNOVER', 'Employee turnover', 'Annualized employee turnover.', 'people', 'people', 'people.head@uptimeusa.example', 'monthly', 'percent', 'lower_better', 1.0, 1.15, 15, 1, 5, $series($months, [13.4, 12.9, 12.4, 12.1, 11.6, 11.0])),
    kpi('ESCALATIONS', 'Open customer escalations', 'Customer escalations still open at period end.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'weekly', 'count', 'lower_better', 1.0, 1.35, 3, 1, 6, $series($weeks, [2, 2, 3, 4, 3, 4, 4, 5])),
    kpi('NRR', 'Net revenue retention', 'Net revenue retention, including expansion and contraction.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.995, 0.97, 104, 0, 10, $series($months, [101.4, 102.0, 102.8, 103.4, 103.9, 104.2])),
    kpi('RETENTION', 'Customer retention', 'Logo retention.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.998, 0.99, 97.8, 0, 11, $series($months, [97.1, 97.3, 97.5, 97.6, 97.7, 97.8])),
    kpi('CHURN', 'Logo churn', 'Customers lost in the period as a percent of the opening book.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'monthly', 'percent', 'lower_better', 1.0, 1.20, 2.5, 0, 12, $series($months, [2.9, 2.7, 2.6, 2.4, 2.3, 2.2])),
    kpi('CSAT', 'CSAT', 'Customer satisfaction score.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.98, 0.90, 90, 0, 13, $series($months, [88, 89, 90, 91, 91, 92])),
    kpi('RENEWAL_RATE', 'Renewal rate', 'Renewals closed divided by renewals due.', 'customer_success', 'customer', 'cs.head@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.95, 0.90, 90, 0, 14, $series($months, [86, 88, 89, 91, 92, 93])),
    kpi('BOOKINGS', 'Bookings', 'New bookings for the month.', 'sales', 'sales', 'sales.head@uptimeusa.example', 'monthly', 'dollars', 'higher_better', 0.95, 0.80, 500000, 0, 20, $series($months, [420000, 455000, 480000, 510000, 530000, 540000])),
    kpi('WIN_RATE', 'Win rate', 'Closed-won opportunities divided by decided opportunities.', 'sales', 'sales', 'sales.head@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.95, 0.80, 30, 0, 21, $series($months, [26, 27, 29, 31, 31, 32])),
    kpi('PIPELINE', 'Pipeline coverage', 'Open pipeline value.', 'sales', 'sales', 'cro@uptimeusa.example', 'monthly', 'dollars', 'higher_better', 0.95, 0.80, 2500000, 0, 22, $series($months, [2100000, 2200000, 2300000, 2400000, 2550000, 2680000])),
    kpi('FIRST_RESPONSE', 'First response', 'Median first response time.', 'service', 'service', 'svc.head@uptimeusa.example', 'weekly', 'minutes', 'lower_better', 1.0, 1.35, 30, 0, 30, $series($weeks, [38, 34, 31, 29, 27, 25, 24, 22])),
    kpi('TICKETS_RESOLVED', 'Tickets resolved', 'Tickets resolved during the week.', 'service', 'service', 'svc.mgr@uptimeusa.example', 'weekly', 'count', 'higher_better', 0.95, 0.85, 180, 0, 31, $series($weeks, [162, 171, 176, 184, 188, 190, 193, 196])),
    kpi('BACKLOG', 'Ticket backlog', 'Open tickets at week end.', 'service', 'service', 'svc.mgr@uptimeusa.example', 'weekly', 'count', 'lower_better', 1.0, 1.25, 40, 0, 32, $series($weeks, [52, 48, 45, 44, 42, 39, 38, 36])),
    kpi('UTILIZATION', 'Technician utilization', 'Billable or productive hours divided by available hours.', 'service', 'service', 'svc.head@uptimeusa.example', 'weekly', 'percent', 'higher_better', 0.95, 0.85, 75, 0, 33, $series($weeks, [71, 73, 74, 76, 77, 76, 78, 78])),
    kpi('MTTR', 'MTTR', 'Mean time to restore, in minutes.', 'service', 'service', 'coo@uptimeusa.example', 'weekly', 'minutes', 'lower_better', 1.0, 1.20, 480, 0, 34, $series($weeks, [540, 510, 490, 470, 450, 430, 410, 390])),
    kpi('SVC_MARGIN', 'Service margin', 'Service delivery margin.', 'service', 'service', 'coo@uptimeusa.example', 'monthly', 'percent', 'higher_better', 0.95, 0.90, 42, 0, 35, $series($months, [38, 39, 40, 41, 42, 43])),
    kpi('HEADCOUNT', 'Headcount', 'Active employees at period end.', 'people', 'people', 'people.head@uptimeusa.example', 'monthly', 'count', 'higher_better', 0.98, 0.95, 180, 0, 40, $series($months, [176, 178, 180, 182, 184, 186])),
    kpi('OPEN_REQS', 'Open requisitions', 'Approved roles not yet filled.', 'people', 'people', 'people.head@uptimeusa.example', 'monthly', 'count', 'lower_better', 1.0, 1.25, 8, 0, 41, $series($months, [12, 11, 10, 9, 8, 7])),
    kpi('TIME_TO_FILL', 'Time to fill', 'Average days from approved req to accepted offer.', 'people', 'people', 'people.head@uptimeusa.example', 'monthly', 'days', 'lower_better', 1.0, 1.15, 45, 0, 42, $series($months, [52, 50, 48, 46, 44, 42])),
    kpi('CASH', 'Cash balance', 'Cash at period end.', 'finance', 'finance', 'cfo@uptimeusa.example', 'monthly', 'dollars', 'higher_better', 0.95, 0.85, 5000000, 0, 50, $series($months, [4100000, 4300000, 4500000, 4700000, 5000000, 5300000])),
    kpi('AR_DAYS', 'AR days', 'Days sales outstanding.', 'finance', 'finance', 'fin.head@uptimeusa.example', 'monthly', 'days', 'lower_better', 1.0, 1.15, 35, 0, 51, $series($months, [41, 39, 38, 36, 34, 32])),
];

foreach ($kpis as $definition) {
    $ownerId = $userIds[$definition['owner']];
    $kpiId = Database::insert(
        'INSERT INTO kpi_definitions (
            code, name, description, department_id, category, owner_user_id, frequency, unit, polarity,
            green_ratio, yellow_ratio, default_target, show_on_company_scorecard, sort_order
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $definition['code'], $definition['name'], $definition['description'],
            $departmentIds[$definition['department']], $definition['category'], $ownerId,
            $definition['frequency'], $definition['unit'], $definition['polarity'],
            $definition['green'], $definition['yellow'], $definition['target'],
            $definition['scorecard'], $definition['sort'],
        ]
    );
    foreach ($definition['history'] as [$start, $end, $actual]) {
        Database::exec(
            'INSERT INTO kpi_targets (kpi_id, period_start, period_end, target_value, created_by) VALUES (?, ?, ?, ?, ?)',
            [$kpiId, $start, $end, $definition['target'], $ownerId]
        );
        $status = KpiMath::status($definition['polarity'], (float) $actual, (float) $definition['target'], (float) $definition['green'], (float) $definition['yellow']);
        KpiService::record(
            $kpiId,
            $start,
            $end,
            (float) $actual,
            'Illustrative sample data.',
            in_array($status, ['yellow', 'red'], true) ? 'Sample review: carried on the Level 10 until the metric returns to Good.' : null,
            'manual',
            null,
            $ownerId,
            true,
            true
        );
    }
}

Database::insert(
    'INSERT INTO kpi_comments (kpi_id, user_id, body) SELECT id, ?, ? FROM kpi_definitions WHERE code = "REV_GROWTH"',
    [$userIds['cfo@uptimeusa.example'], 'Growth is trailing the 12% plan. The lever is pipeline conversion, not discounting. Sample commentary.']
);

$revenueActuals = [2050000, 2080000, 2150000, 2180000, 2220000, 2260000, 2300000, 2340000, 2380000, 2400000, 2440000];
$priorTotal = 22878228.78;
$ebitdaTotal = 4200000.0;
$ebitdaBudget = 3954802.26;
$revenuePrior = plug($revenueActuals, $priorTotal, static fn (float $actual): float => round($actual / 1.084, 2));
$ebitda = plug($revenueActuals, $ebitdaTotal, static fn (float $actual): float => round($ebitdaTotal * $actual / 24800000, 2));
$ebitdaBudgets = plug($revenueActuals, $ebitdaBudget, static fn (float $actual): float => round($ebitdaBudget * $actual / 24800000, 2));
$cfo = $userIds['cfo@uptimeusa.example'];
for ($month = 1; $month <= 11; $month++) {
    $start = sprintf('2026-%02d-01', $month);
    $end = (new DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
    $index = $month - 1;
    $actual = $revenueActuals[$index];
    line($start, $end, 'revenue', 'Revenue', $actual, round($actual / 1.025, 2), (float) $revenuePrior[$index], $cfo);
    line($start, $end, 'ebitda', 'Adjusted EBITDA', (float) $ebitda[$index], (float) $ebitdaBudgets[$index], null, $cfo);
    line($start, $end, 'operating_cash', 'Operating cash flow', round($actual * 0.125, 2), null, null, $cfo);
    line($start, $end, 'ar_balance', 'Accounts receivable', 2800000 - ($index * 31818), null, null, $cfo);
    line($start, $end, 'cash_balance', 'Cash balance', 4100000 + ($index * 120000), null, null, $cfo);
}

$cro = $userIds['cro@uptimeusa.example'];
$deals = [
    ['Harbor Medical expansion', 'Harbor Medical', 'negotiation', 420000, 28000, 70, '2026-12-18'],
    ['City of Redmond network', 'City of Redmond', 'proposal', 310000, 18000, 55, '2027-01-15'],
    ['Northwind Logistics', 'Northwind Logistics', 'qualified', 90000, 8000, 40, '2027-02-01'],
    ['Brightside Dental group', 'Brightside Dental', 'won', 72000, 6000, 100, '2026-11-12'],
    ['Cedar Schools', 'Cedar Schools', 'lead', 150000, 11000, 20, '2027-03-01'],
    ['Pinnacle Manufacturing', 'Pinnacle Manufacturing', 'proposal', 260000, 19000, 45, '2026-12-20'],
];
foreach ($deals as [$name, $customer, $stage, $amount, $mrr, $probability, $close]) {
    Database::insert(
        'INSERT INTO sales_pipeline (name, customer_name, stage, amount, mrr_amount, probability, owner_user_id, expected_close, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$name, $customer, $stage, $amount, $mrr, $probability, $cro, $close, 'Illustrative sample opportunity.']
    );
}

$cs = $userIds['cs.head@uptimeusa.example'];
$customers = [
    ['Harbor Medical', 'Healthcare', 42000, 'at_risk', '2026-12-01', 4.2],
    ['City of Redmond', 'Public sector', 31000, 'active', '2027-03-01', 4.6],
    ['Northwind Logistics', 'Logistics', 18000, 'active', '2027-01-15', 4.4],
    ['Brightside Dental', 'Healthcare', 6000, 'active', '2027-06-01', 4.8],
    ['Cedar Schools', 'Education', 15000, 'active', '2027-04-01', 4.5],
    ['Pinnacle Manufacturing', 'Industrial', 22000, 'active', '2027-02-01', 4.3],
    ['Lakeside Credit Union', 'Financial', 27000, 'active', '2026-12-15', 4.7],
];
foreach ($customers as [$name, $segment, $mrr, $status, $renewal, $csat]) {
    Database::insert(
        'INSERT INTO customers (name, segment, mrr, started_on, renewal_on, status, csat, owner_user_id, notes)
         VALUES (?, ?, ?, "2024-01-15", ?, ?, ?, ?, ?)',
        [$name, $segment, $mrr, $renewal, $status, $csat, $cs, 'Sample watchlist excerpt, not the full customer book.']
    );
}

Database::insert(
    'INSERT INTO service_snapshots (period_start, period_end, sla_pct, first_response_minutes, tickets_resolved, backlog, utilization_pct, mttr_minutes, notes, submitted_by, submitted_at)
     VALUES ("2026-11-23", "2026-11-29", 97.2, 22, 196, 36, 78, 390, "Illustrative Monday pack.", ?, "2026-11-30 08:30:00")',
    [$userIds['svc.mgr@uptimeusa.example']]
);
Database::insert(
    'INSERT INTO people_snapshots (period_start, period_end, headcount, hires, terminations, open_reqs, turnover_pct, time_to_fill_days, notes, submitted_by, submitted_at)
     VALUES ("2026-11-01", "2026-11-30", 186, 3, 1, 7, 11.0, 42, "Illustrative people snapshot.", ?, "2026-11-30 08:40:00")',
    [$userIds['people.head@uptimeusa.example']]
);

$rockIds = [];
$rockIds['service'] = rock('Standardize service delivery', 'One delivery model across every pod.', 'service', 'coo@uptimeusa.example', 1, 75, 'on_track', [
    ['Document the standard stack', '2026-10-15', 1],
    ['Train dispatch and pod leads', '2026-11-01', 1],
    ['Pilot on two pods', '2026-11-20', 1],
    ['Roll out to every pod', '2026-12-20', 0],
]);
$rockIds['sales'] = rock('Improve sales pipeline', 'Clean the forecast and rebuild stage discipline.', 'sales', 'cro@uptimeusa.example', 1, 50, 'off_track', [
    ['Rebuild stage definitions', '2026-10-31', 1],
    ['Clear stale opportunities', '2026-11-15', 1],
    ['Install a weekly forecast', '2026-12-05', 0],
    ['Hire two account executives', '2026-12-31', 0],
]);
$rockIds['deal'] = rock('Complete acquisition integration', 'Finish the Northline Networks integration.', 'corpdev', 'corp.head@uptimeusa.example', 1, 90, 'on_track', [
    ['Cut over the PSA', '2026-09-30', 1],
    ['Notify every inherited customer', '2026-10-15', 1],
    ['Retire duplicate remote tools', '2026-12-15', 0],
]);
rock('Cut repeat tickets', 'Reduce repeat incidents on the standard stack.', 'service', 'svc.head@uptimeusa.example', 0, 40, 'on_track', [
    ['Tag repeat categories', '2026-11-15', 1],
    ['Publish the top five fixes', '2026-12-20', 0],
]);
rock('Finish certification labs', 'Complete the technician certification assigned to Jamie Ortiz.', 'service', 'employee@uptimeusa.example', 0, 60, 'on_track', [
    ['Finish the lab workbook', '2026-12-10', 0],
]);

$issues = [
    ['Acme VPN instability', 'Sample customer escalation. Intermittent tunnels after the firewall change.', 'customer_success', 'cs.head@uptimeusa.example', 'high', 'open'],
    ['Harbor Medical after-hours coverage', 'Sample customer escalation. Night coverage missed two pages.', 'customer_success', 'cs.head@uptimeusa.example', 'high', 'open'],
    ['Northwind onboarding delays', 'Sample customer escalation. Cutover tasks are a week behind.', 'customer_success', 'cs.head@uptimeusa.example', 'medium', 'open'],
    ['Brightside billing dispute', 'Sample customer escalation. First invoice does not match the order form.', 'finance', 'fin.head@uptimeusa.example', 'medium', 'open'],
    ['City of Redmond change window', 'Sample customer escalation. A change ran outside the approved window.', 'service', 'svc.head@uptimeusa.example', 'high', 'discussing'],
];
foreach ($issues as [$title, $description, $department, $owner, $priority, $status]) {
    Database::insert(
        'INSERT INTO issues (title, description, department_id, owner_user_id, priority, status, identified_at, created_by)
         VALUES (?, ?, ?, ?, ?, ?, "2026-11-20", ?)',
        [$title, $description, $departmentIds[$department], $userIds[$owner], $priority, $status, $userIds['coo@uptimeusa.example']]
    );
}
Database::insert(
    'INSERT INTO issues (title, description, department_id, owner_user_id, priority, status, solution, solved_at, identified_at, created_by)
     VALUES (?, ?, ?, ?, "medium", "solved", ?, "2026-11-23 10:00:00", "2026-11-10", ?)',
    [
        'Dispatch coverage gap',
        'Sample issue from the prior Level 10. Coverage was thin on a holiday week.',
        $departmentIds['service'],
        $userIds['coo@uptimeusa.example'],
        'Added a rotating on-call backup.',
        $userIds['coo@uptimeusa.example'],
    ]
);

$todos = [
    ['Confirm backup job on the Acme cluster', 'employee@uptimeusa.example', 'service', '2026-12-02', 'open'],
    ['Publish the Monday service pack', 'svc.mgr@uptimeusa.example', 'service', '2026-11-30', 'open'],
    ['Review stalled proposals over $100K', 'cro@uptimeusa.example', 'sales', '2026-12-05', 'open'],
    ['Close the duplicate remote-tool list', 'corp.head@uptimeusa.example', 'corpdev', '2026-12-15', 'open'],
    ['Update the VPN knowledge-base article', 'employee@uptimeusa.example', 'service', '2026-11-20', 'done'],
    ['Send the Q3 board appendix', 'cfo@uptimeusa.example', 'finance', '2026-11-22', 'done'],
];
foreach ($todos as [$title, $assignee, $department, $due, $status]) {
    Database::insert(
        'INSERT INTO todos (title, description, assignee_user_id, department_id, due_date, status, completed_at, created_by)
         VALUES (?, "Illustrative sample to-do.", ?, ?, ?, ?, ?, ?)',
        [
            $title,
            $userIds[$assignee],
            $departmentIds[$department],
            $due,
            $status,
            $status === 'done' ? $due . ' 16:00:00' : null,
            $userIds['coo@uptimeusa.example'],
        ]
    );
}

$closedId = Database::insert(
    'INSERT INTO meetings (title, meeting_type, scheduled_at, facilitator_user_id, segue_notes, headlines, scorecard_notes, rock_notes, ids_notes, rating, rating_notes, status)
     VALUES (?, "level10", "2026-11-23 09:00:00", ?, ?, ?, ?, ?, ?, 8.5, ?, "closed")',
    [
        'Level 10 — November 23',
        $userIds['coo@uptimeusa.example'],
        'Personal bests, then straight into the scorecard. Sample meeting.',
        'Northline billing questions are calming down. Two enterprise proposals moved to negotiation.',
        'SLA recovered. Revenue growth and margin stayed on watch.',
        'Service standardization is on pace. Pipeline rock is behind.',
        'Solved the holiday dispatch gap. Customer escalations stayed open.',
        'Useful meeting. Too long on one customer story.',
    ]
);
$openId = Database::insert(
    'INSERT INTO meetings (title, meeting_type, scheduled_at, facilitator_user_id, status)
     VALUES ("Level 10 — November 30", "level10", "2026-11-30 09:00:00", ?, "in_progress")',
    [$userIds['coo@uptimeusa.example']]
);
\App\Domain\MeetingService::attachOpenItems($openId, null);
\App\Domain\MeetingService::snapshotScorecard($openId, null);
foreach (['ceo@uptimeusa.example', 'cfo@uptimeusa.example', 'coo@uptimeusa.example', 'cro@uptimeusa.example', 'svc.head@uptimeusa.example', 'sales.head@uptimeusa.example', 'cs.head@uptimeusa.example'] as $email) {
    Database::exec('INSERT INTO meeting_attendees (meeting_id, user_id) VALUES (?, ?)', [$openId, $userIds[$email]]);
    Database::exec('INSERT INTO meeting_attendees (meeting_id, user_id) VALUES (?, ?)', [$closedId, $userIds[$email]]);
}

$acquisitionId = Database::insert(
    'INSERT INTO acquisitions (name, target_company, status, close_date, synergy_target, synergy_realized, owner_user_id, notes)
     VALUES ("Northline Networks integration", "Northline Networks", "integrating", "2026-08-15", 1200000, 900000, ?, ?)',
    [$userIds['corp.head@uptimeusa.example'], 'Illustrative acquisition. Integration is the company rock at 90 percent.']
);
foreach ([
    ['PSA cutover', '2026-09-30', 100, 'complete'],
    ['Customer communication', '2026-10-15', 100, 'complete'],
    ['Billing migration', '2026-11-30', 80, 'in_progress'],
    ['Retire duplicate remote tools', '2026-12-15', 70, 'in_progress'],
] as [$title, $due, $percent, $status]) {
    Database::insert(
        'INSERT INTO integration_milestones (acquisition_id, title, due_date, percent_complete, status, owner_user_id, notes)
         VALUES (?, ?, ?, ?, ?, ?, "Illustrative sample milestone.")',
        [$acquisitionId, $title, $due, $percent, $status, $userIds['corp.head@uptimeusa.example']]
    );
}

$goals = [
    ['vision', 'Be the most trusted managed service operator for mid-market US businesses.', 'Calm operations and measurable outcomes.', null, null, null, 'ceo@uptimeusa.example', 1],
    ['annual', 'Grow revenue 12 percent', 'The 2026 plan.', 'Revenue growth', '12%', 2026, 'ceo@uptimeusa.example', 2],
    ['annual', 'Reach an 18 percent adjusted EBITDA margin', null, 'EBITDA margin', '18%', 2026, 'cfo@uptimeusa.example', 3],
    ['annual', 'Hold NRR at or above 104 percent', null, 'NRR', '104%', 2026, 'cro@uptimeusa.example', 4],
    ['annual', 'Hold SLA compliance at or above 95 percent', null, 'SLA compliance', '95%', 2026, 'coo@uptimeusa.example', 5],
    ['budget', '2026 operating plan', 'Revenue and margin targets above, with the quarterly rocks as the traction.', null, null, 2026, 'cfo@uptimeusa.example', 6],
    ['long_term', 'Reach a $40M revenue run-rate', null, 'Revenue run-rate', '$40M by 2028', 2028, 'ceo@uptimeusa.example', 7],
    ['long_term', 'Complete three integrated acquisitions', null, 'Integrated acquisitions', '3', 2028, 'corp.head@uptimeusa.example', 8],
    ['annual', 'Complete technician certification', 'Assigned goal for Jamie Ortiz.', 'Certification', 'Complete by Dec 31', 2026, 'employee@uptimeusa.example', 9],
];
foreach ($goals as [$horizon, $title, $description, $metric, $target, $year, $owner, $sort]) {
    Database::insert(
        'INSERT INTO strategic_goals (horizon, title, description, metric, target_value, fiscal_year, owner_user_id, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$horizon, $title, $description, $metric, $target, $year, $userIds[$owner], $sort]
    );
}
foreach ([
    ['Own the outcome', 'If it is in our stack, it is ours to finish.', 1],
    ['Tell the truth early', 'Bad news moves in the open, while there is still time.', 2],
    ['Make it simple', 'One way of working beats a clever local variant.', 3],
    ['Leave it better', 'Every ticket, deal, and acquisition should be cleaner than we found it.', 4],
] as [$title, $description, $sort]) {
    Database::insert('INSERT INTO company_values (title, description, sort_order) VALUES (?, ?, ?)', [$title, $description, $sort]);
}

$ceoSeat = Database::insert(
    'INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, department_id, sort_order) VALUES (?, ?, ?, ?, 1)',
    ['Chief Executive Officer', 'Vision, company scorecard, capital allocation.', $userIds['ceo@uptimeusa.example'], $departmentIds['executive']]
);
$cfoSeat = Database::insert(
    'INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 2)',
    ['Chief Financial Officer', 'Revenue, EBITDA, cash, and the operating plan.', $userIds['cfo@uptimeusa.example'], $ceoSeat, $departmentIds['finance']]
);
$cooSeat = Database::insert(
    'INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 3)',
    ['Chief Operating Officer', 'Service delivery, people operations, Level 10.', $userIds['coo@uptimeusa.example'], $ceoSeat, $departmentIds['service']]
);
$croSeat = Database::insert(
    'INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 4)',
    ['Chief Revenue Officer', 'Pipeline, bookings, retention, and expansion.', $userIds['cro@uptimeusa.example'], $ceoSeat, $departmentIds['sales']]
);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 5)', ['Controller', 'Close, AR, and management reporting.', $userIds['fin.head@uptimeusa.example'], $cfoSeat, $departmentIds['finance']]);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 6)', ['Director of Service', 'SLA, desks, and the standard stack.', $userIds['svc.head@uptimeusa.example'], $cooSeat, $departmentIds['service']]);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 7)', ['VP of People', 'Headcount, hiring, and turnover.', $userIds['people.head@uptimeusa.example'], $cooSeat, $departmentIds['people']]);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 8)', ['VP of Sales', 'Forecast and new logos.', $userIds['sales.head@uptimeusa.example'], $croSeat, $departmentIds['sales']]);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 9)', ['Director of Customer Success', 'Retention, NRR, and escalations.', $userIds['cs.head@uptimeusa.example'], $croSeat, $departmentIds['customer_success']]);
Database::insert('INSERT INTO accountability_chart (seat_title, roles_responsibilities, user_id, reports_to_id, department_id, sort_order) VALUES (?, ?, ?, ?, ?, 10)', ['VP of Corporate Development', 'Acquisitions and integration milestones.', $userIds['corp.head@uptimeusa.example'], $ceoSeat, $departmentIds['corpdev']]);

Database::insert(
    'INSERT INTO sops (code, title, department_id, body, owner_user_id, version) VALUES (?, ?, ?, ?, ?, "1.0")',
    [
        'SOP-SVC-001',
        'Incident response',
        $departmentIds['service'],
        "1. Acknowledge the incident in the PSA within 15 minutes.\n2. Assign a commander and a communicator.\n3. Update the customer every 30 minutes until restored.\n4. Write the corrective action before the next Monday pack.\n\nIllustrative sample process.",
        $userIds['svc.head@uptimeusa.example'],
    ]
);
Database::insert(
    'INSERT INTO sops (code, title, department_id, body, owner_user_id, version) VALUES (?, ?, ?, ?, ?, "1.0")',
    [
        'SOP-CS-001',
        'Renewal desk',
        $departmentIds['customer_success'],
        "1. Open the renewal 120 days out.\n2. Confirm value, risk, and the expansion idea.\n3. Escalate anything at risk before day 60.\n4. Record the result on the customer scorecard.\n\nIllustrative sample process.",
        $userIds['cs.head@uptimeusa.example'],
    ]
);

Database::insert(
    'INSERT INTO integration_sources (name, connector, config_json, active) VALUES (?, "csv", ?, 1)',
    ['Weekly KPI CSV', json_encode(['note' => 'Sample source. Upload a CSV; nothing is pulled from a vendor.'], JSON_THROW_ON_ERROR)]
);
Database::insert(
    'INSERT INTO integration_sources (name, connector, config_json, active) VALUES ("Autotask", "autotask", ?, 0), ("Datto RMM", "datto_rmm", ?, 0), ("Halo PSA", "halo_psa", ?, 0)',
    [
        json_encode(['base_url' => '', 'account' => '', 'api_key' => ''], JSON_THROW_ON_ERROR),
        json_encode(['base_url' => '', 'account' => '', 'api_key' => ''], JSON_THROW_ON_ERROR),
        json_encode(['base_url' => '', 'account' => '', 'api_key' => ''], JSON_THROW_ON_ERROR),
    ]
);

$expect = [
    'REV_GROWTH' => 'yellow',
    'EBITDA_MARGIN' => 'yellow',
    'NEW_MRR' => 'green',
    'SLA_COMPLIANCE' => 'green',
    'TURNOVER' => 'green',
    'ESCALATIONS' => 'red',
    'NRR' => 'green',
    'RETENTION' => 'green',
];
foreach ($expect as $code => $status) {
    $row = Database::one(
        'SELECT m.status, m.actual_value FROM kpi_measurements m
         JOIN kpi_definitions d ON d.id = m.kpi_id
         WHERE d.code = ? AND m.is_current = 1
         ORDER BY m.period_end DESC, m.id DESC LIMIT 1',
        [$code]
    );
    if ($row === null || $row['status'] !== $status) {
        fwrite(STDERR, "Expected {$code} to be {$status}, got " . ($row['status'] ?? 'none') . "\n");
        exit(1);
    }
    echo $code . ' ' . $row['actual_value'] . ' ' . $row['status'] . "\n";
}

$finance = Database::one(
    "SELECT
        SUM(CASE WHEN line_code = 'revenue' THEN actual_amount END) AS revenue,
        SUM(CASE WHEN line_code = 'revenue' THEN prior_amount END) AS prior_amount,
        SUM(CASE WHEN line_code = 'ebitda' THEN actual_amount END) AS ebitda,
        SUM(CASE WHEN line_code = 'ebitda' THEN budget_amount END) AS ebitda_budget
     FROM financial_entries"
);
$growth = round(((float) $finance['revenue'] - (float) $finance['prior_amount']) / (float) $finance['prior_amount'] * 100, 1);
$ebitdaDelta = round(((float) $finance['ebitda'] - (float) $finance['ebitda_budget']) / (float) $finance['ebitda_budget'] * 100, 1);
$margin = round((float) $finance['ebitda'] / (float) $finance['revenue'] * 100, 1);
if ($growth !== 8.4 || $ebitdaDelta !== 6.2 || $margin !== 16.9) {
    fwrite(STDERR, "Financial snapshot mismatch: growth {$growth}, ebitda {$ebitdaDelta}, margin {$margin}\n");
    exit(1);
}
foreach (['Standardize service delivery' => 75, 'Improve sales pipeline' => 50, 'Complete acquisition integration' => 90] as $title => $percent) {
    $rock = Database::one('SELECT percent_complete FROM quarterly_rocks WHERE title = ?', [$title]);
    if ($rock === null || (float) $rock['percent_complete'] !== (float) $percent) {
        fwrite(STDERR, "Rock mismatch for {$title}\n");
        exit(1);
    }
}

echo "Revenue YTD {$finance['revenue']} ({$growth}% vs prior)\n";
echo "Adjusted EBITDA {$finance['ebitda']} ({$ebitdaDelta}% vs budget)\n";
echo "EBITDA margin {$margin}%\n";
echo "Sample data seeded. Password was taken from DEMO_PASSWORD and is documented only in the README.\n";

/** @param list<array{0:string,1:string,2:float|int}> $history */
function kpi(
    string $code, string $name, string $description, string $department, string $category, string $owner,
    string $frequency, string $unit, string $polarity, float $green, float $yellow, float $target,
    int $scorecard, int $sort, array $history
): array {
    return compact('code', 'name', 'description', 'department', 'category', 'owner', 'frequency', 'unit', 'polarity', 'green', 'yellow', 'target', 'scorecard', 'sort', 'history');
}

/** @param list<float|int> $weights @param callable(float): float $each */
function plug(array $weights, float $total, callable $each): array
{
    $values = [];
    $allocated = 0.0;
    $last = count($weights) - 1;
    foreach ($weights as $index => $weight) {
        if ($index === $last) {
            $values[] = number_format($total - $allocated, 2, '.', '');
            break;
        }
        $value = $each((float) $weight);
        $values[] = number_format($value, 2, '.', '');
        $allocated += $value;
    }
    return $values;
}

function line(string $start, string $end, string $code, string $name, float|string $actual, float|string|null $budget, float|string|null $prior, int $userId): void
{
    Database::insert(
        'INSERT INTO financial_entries (period_start, period_end, line_code, line_name, actual_amount, budget_amount, prior_amount, notes, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, "Illustrative sample.", ?)',
        [$start, $end, $code, $name, $actual, $budget, $prior, $userId]
    );
}

/** @param list<array{0:string,1:string,2:int}> $milestones */
function rock(string $title, string $description, string $department, string $ownerEmail, int $company, float $percent, string $status, array $milestones): int
{
    global $departmentIds, $userIds;
    $id = Database::insert(
        'INSERT INTO quarterly_rocks (title, description, quarter, department_id, owner_user_id, company_level, percent_complete, status, due_date)
         VALUES (?, ?, "2026-Q4", ?, ?, ?, ?, ?, "2026-12-31")',
        [$title, $description . ' Illustrative sample rock.', $departmentIds[$department], $userIds[$ownerEmail], $company, $percent, $status]
    );
    $sort = 1;
    foreach ($milestones as [$milestone, $due, $done]) {
        Database::insert(
            'INSERT INTO rock_milestones (rock_id, title, due_date, done, sort_order) VALUES (?, ?, ?, ?, ?)',
            [$id, $milestone, $due, $done, $sort++]
        );
    }
    return $id;
}
