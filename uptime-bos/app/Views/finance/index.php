<?php $revenue = (float) ($totals['revenue'] ?? 0); $prior = (float) ($totals['revenue_prior'] ?? 0); $ebitda = (float) ($totals['ebitda'] ?? 0); $budget = (float) ($totals['ebitda_budget'] ?? 0); ?>
<div class="stat-grid mb-3">
  <div class="hero-card"><div class="label">Revenue</div><div class="value"><?= money_value($revenue, true) ?></div><div class="muted"><?= $prior > 0 ? e(\App\Domain\Format::signedPercent((($revenue - $prior) / $prior) * 100)) . ' vs prior year' : '' ?></div></div>
  <div class="hero-card"><div class="label">Adjusted EBITDA</div><div class="value"><?= money_value($ebitda, true) ?></div><div class="muted"><?= $budget > 0 ? e(\App\Domain\Format::signedPercent((($ebitda - $budget) / $budget) * 100)) . ' vs budget' : '' ?></div></div>
  <div class="hero-card"><div class="label">EBITDA margin</div><div class="value"><?= $revenue > 0 ? e(number_format($ebitda / $revenue * 100, 1) . '%') : '—' ?></div><div class="muted">Operating cash <?= money_value($totals['operating_cash'] ?? 0, true) ?></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-7"><section class="panel"><h2 class="section-title">Finance KPIs</h2><?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?></section></div>
  <div class="col-lg-5">
    <?php if ($canEdit): ?>
      <section class="panel">
        <h2 class="section-title">Update a line</h2>
        <form method="post" action="<?= e(url('/finance')) ?>">
          <?= csrf_field() ?>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Start</label><input class="form-control" type="date" name="period_start" value="<?= e($periodStart) ?>" required></div>
            <div class="col-6"><label class="form-label">End</label><input class="form-control" type="date" name="period_end" value="<?= e($periodEnd) ?>" required></div>
            <div class="col-12"><label class="form-label">Line</label>
              <select class="form-select" name="line_code">
                <option value="revenue">Revenue</option>
                <option value="ebitda">Adjusted EBITDA</option>
                <option value="operating_cash">Operating cash flow</option>
                <option value="ar_balance">Accounts receivable</option>
                <option value="cash_balance">Cash balance</option>
              </select>
            </div>
            <div class="col-4"><label class="form-label">Actual</label><input class="form-control" name="actual_amount" required></div>
            <div class="col-4"><label class="form-label">Budget</label><input class="form-control" name="budget_amount"></div>
            <div class="col-4"><label class="form-label">Prior</label><input class="form-control" name="prior_amount"></div>
            <div class="col-12"><label class="form-label">Note</label><textarea class="form-control" name="notes" rows="2" placeholder="Required if revenue growth or margin lands on Watch or Off track"></textarea></div>
          </div>
          <button class="btn btn-ink mt-3">Save line</button>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>
<section class="panel mt-3">
  <h2 class="section-title">Ledger</h2>
  <div class="table-responsive">
    <table class="table table-sm">
      <thead><tr><th>Period</th><th>Line</th><th class="num">Actual</th><th class="num">Budget</th><th class="num">Prior</th></tr></thead>
      <tbody>
      <?php foreach ($entries as $entry): ?>
        <tr>
          <td><?= e($entry['period_start']) ?></td>
          <td><?= e($entry['line_name']) ?></td>
          <td class="num"><?= money_value($entry['actual_amount']) ?></td>
          <td class="num"><?= money_value($entry['budget_amount']) ?></td>
          <td class="num"><?= money_value($entry['prior_amount']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
