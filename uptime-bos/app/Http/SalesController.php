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

final class SalesController extends Controller
{
    /** @param array<string, mixed> $params */
    public function index(array $params = []): void
    {
        Auth::require('sales.view');
        $deals = Database::all(
            'SELECT p.*, u.name AS owner_name
             FROM sales_pipeline p
             LEFT JOIN users u ON u.id = p.owner_user_id
             ORDER BY FIELD(p.stage, "negotiation","proposal","qualified","lead","won","lost"), p.amount DESC'
        );
        $open = array_filter($deals, static fn (array $deal): bool => !in_array($deal['stage'], ['won', 'lost'], true));
        $weighted = 0.0;
        $mrr = 0.0;
        foreach ($open as $deal) {
            $weighted += (float) $deal['amount'] * ((float) ($deal['probability'] ?? 0) / 100);
            $mrr += (float) ($deal['mrr_amount'] ?? 0);
        }
        [$start, $end] = Periods::current('monthly');
        $this->render('sales/index', [
            'title' => 'Sales & Marketing',
            'deals' => $deals,
            'pipelineAmount' => array_sum(array_map(static fn (array $deal): float => (float) $deal['amount'], $open)),
            'weighted' => $weighted,
            'openMrr' => $mrr,
            'kpis' => KpiService::listVisible(Auth::user(), 'sales'),
            'canEdit' => Rbac::can('sales.edit'),
            'owners' => \App\Domain\Access::users(),
            'periodStart' => $start,
            'periodEnd' => $end,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function storeDeal(array $params = []): void
    {
        Auth::require('sales.edit');
        try {
            $name = post_string('name');
            $stage = post_string('stage');
            $amount = post_float('amount');
            $stages = ['lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];
            if ($name === '' || $amount === null || !in_array($stage, $stages, true)) {
                throw new ValidationException('Deal name, stage, and amount are required.');
            }
            $id = Database::insert(
                'INSERT INTO sales_pipeline (name, customer_name, stage, amount, mrr_amount, probability, owner_user_id, expected_close, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $name,
                    post_string('customer_name') !== '' ? post_string('customer_name') : null,
                    $stage,
                    $amount,
                    post_float('mrr_amount'),
                    post_float('probability'),
                    post_int('owner_user_id'),
                    post_date('expected_close'),
                    post_string('notes') !== '' ? post_string('notes') : null,
                ]
            );
            Audit::log('sales.deal', 'sales_pipeline', $id, 'Added deal ' . $name);
            Flash::set('success', 'Deal added to the pipeline.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/sales');
    }

    /** @param array<string, mixed> $params */
    public function updateDeal(array $params): void
    {
        Auth::require('sales.edit');
        $id = (int) $params['id'];
        $stage = post_string('stage');
        $stages = ['lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];
        if (!in_array($stage, $stages, true) || Database::one('SELECT id FROM sales_pipeline WHERE id = ?', [$id]) === null) {
            Flash::set('danger', 'That deal could not be updated.');
            redirect('/sales');
        }
        Database::exec('UPDATE sales_pipeline SET stage = ? WHERE id = ?', [$stage, $id]);
        Audit::log('sales.stage', 'sales_pipeline', $id, 'Stage set to ' . $stage);
        Flash::set('success', 'Stage updated.');
        redirect('/sales');
    }

    /** @param array<string, mixed> $params */
    public function actual(array $params = []): void
    {
        Auth::require('sales.edit');
        $code = strtoupper(post_string('kpi_code'));
        if (!in_array($code, ['NEW_MRR', 'BOOKINGS', 'WIN_RATE', 'PIPELINE'], true)) {
            Flash::set('danger', 'That metric is not part of sales entry.');
            redirect('/sales');
        }
        try {
            $result = MetricEntry::submit(Auth::user(), $code, ['sales']);
            Flash::set('success', 'Sales actual saved. Status is ' . Format::statusLabel($result['status']) . '.');
        } catch (ValidationException $e) {
            Flash::set('danger', $e->getMessage());
        }
        redirect('/sales');
    }
}
