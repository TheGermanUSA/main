<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Rbac;
use App\Domain\KpiService;

final class ReportController extends Controller
{
    /** @param array<string, mixed> $params */
    public function scorecard(array $params = []): void
    {
        Auth::requireLogin();
        if (!Rbac::can('dashboard.view') && !Rbac::can('kpi.view')) {
            \App\Core\Http::abort(403, 'You cannot view this report.');
        }
        $user = Auth::user();
        $this->render('reports/scorecard', [
            'title' => 'Company scorecard',
            'scorecard' => KpiService::listVisible($user, null, true),
            'rocks' => Database::all(
                'SELECT r.*, u.name AS owner_name FROM quarterly_rocks r
                 LEFT JOIN users u ON u.id = r.owner_user_id
                 WHERE r.company_level = 1 ORDER BY r.id'
            ),
            'printedAt' => (new \DateTimeImmutable('now'))->format('M j, Y g:i A T'),
        ], 'print');
    }
}
