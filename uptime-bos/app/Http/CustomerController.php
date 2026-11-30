<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Rbac;
use App\Domain\Format;
use App\Domain\KpiService;
use App\Domain\MetricEntry;
use App\Domain\Periods;
use App\Domain\ValidationException;

final class CustomerController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('customers.view');
        [$start, $end] = Periods::current('monthly');
        $this->render('customers/index', [
            'title' => 'Customer Success',
            'customers' => Database::all(
                'SELECT c.*, u.name AS owner_name FROM customers c
                 LEFT JOIN users u ON u.id = c.owner_user_id
                 ORDER BY FIELD(c.status, "at_risk","active","churned"), c.name'
            ),
            'kpis' => KpiService::listVisible(Auth::user(), 'customer'),
            'canEdit' => Rbac::can('customers.edit'),
            'owners' => \App\Domain\Access::users(),
            'periodStart' => $start,
            'periodEnd' => $end,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function store(array $params = []): void
    {
        Auth::require('customers.edit');
        try {
            $name = post_string('name');
            $status = post_string('status');
            $mrr = post_float('mrr');
            if ($name === '' || $mrr === null || !in_array($status, ['active', 'at_risk', 'churned'], true)) {
                throw new ValidationException('Name, MRR, and status are required.');
            }
            $id = Database::insert(
                'INSERT INTO customers (name, segment, mrr, started_on, renewal_on, status, csat, owner_user_id, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $name,
                    post_string('segment') !== '' ? post_string('segment') : null,
                    $mrr,
                    post_date('started_on'),
                    post_date('renewal_on'),
                    $status,
                    post_float('csat'),
                    post_int('owner_user_id'),
                    post_string('notes') !== '' ? post_string('notes') : null,
                ]
            );
            Audit::log('customer.create', 'customer', $id, 'Added customer ' . $name);
            Flash::set('success', 'Customer added to the watchlist.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/customers');
    }

    /** @param array<string, mixed> $params */
    public function update(array $params): void
    {
        Auth::require('customers.edit');
        $id = (int) $params['id'];
        $status = post_string('status');
        if (!in_array($status, ['active', 'at_risk', 'churned'], true)) {
            Flash::set('danger', 'Status is not valid.');
            redirect('/customers');
        }
        $mrr = post_float('mrr');
        Database::exec(
            'UPDATE customers SET status = ?, mrr = COALESCE(?, mrr), renewal_on = COALESCE(?, renewal_on), notes = COALESCE(?, notes) WHERE id = ?',
            [$status, $mrr, post_date('renewal_on'), post_string('notes') !== '' ? post_string('notes') : null, $id]
        );
        Audit::log('customer.update', 'customer', $id, 'Updated customer status to ' . $status);
        Flash::set('success', 'Customer updated.');
        redirect('/customers');
    }

    /** @param array<string, mixed> $params */
    public function actual(array $params = []): void
    {
        Auth::require('customers.edit');
        $code = strtoupper(post_string('kpi_code'));
        if (!in_array($code, ['NRR', 'RETENTION', 'CHURN', 'CSAT', 'RENEWAL_RATE', 'ESCALATIONS'], true)) {
            Flash::set('danger', 'That metric is not part of customer entry.');
            redirect('/customers');
        }
        try {
            $result = MetricEntry::submit(Auth::user(), $code, ['customer']);
            Flash::set('success', 'Customer metric saved. Status is ' . Format::statusLabel($result['status']) . '.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/customers');
    }
}
