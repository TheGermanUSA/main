<p class="muted">Watchlist excerpt. Retention, NRR, churn, and CSAT are recorded as KPIs, not inferred from this short list.</p>
<div class="row g-3">
  <div class="col-lg-8">
    <section class="panel mb-3">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Customer</th><th>Status</th><th class="num">MRR</th><th>Renewal</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($customers as $customer): ?>
            <tr>
              <td><?= e($customer['name']) ?><div class="muted"><?= e($customer['segment'] ?? '') ?></div></td>
              <td><?= e($customer['status']) ?></td>
              <td class="num"><?= money_value($customer['mrr']) ?></td>
              <td><?= e($customer['renewal_on'] ?? '—') ?></td>
              <td>
                <?php if ($canEdit): ?>
                  <form method="post" action="<?= e(url('/customers/' . $customer['id'])) ?>" class="d-flex gap-1">
                    <?= csrf_field() ?>
                    <select class="form-select form-select-sm" name="status">
                      <?php foreach (['active','at_risk','churned'] as $status): ?><option <?= $customer['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary">Save</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <section class="panel"><?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?></section>
  </div>
  <div class="col-lg-4">
    <?php if ($canEdit): ?>
      <section class="panel mb-3">
        <h2 class="section-title">Add customer</h2>
        <form method="post" action="<?= e(url('/customers')) ?>">
          <?= csrf_field() ?>
          <div class="mb-2"><input class="form-control" name="name" placeholder="Name" required></div>
          <div class="mb-2"><input class="form-control" name="segment" placeholder="Segment"></div>
          <div class="mb-2"><input class="form-control" name="mrr" placeholder="MRR" required></div>
          <div class="mb-2"><select class="form-select" name="status"><option>active</option><option>at_risk</option><option>churned</option></select></div>
          <div class="row g-2 mb-2"><div class="col"><input class="form-control" type="date" name="renewal_on"></div><div class="col"><input class="form-control" name="csat" placeholder="CSAT"></div></div>
          <button class="btn btn-ink">Add</button>
        </form>
      </section>
      <section class="panel">
        <h2 class="section-title">Enter a customer actual</h2>
        <form method="post" action="<?= e(url('/customers/actuals')) ?>">
          <?= csrf_field() ?>
          <div class="mb-2"><select class="form-select" name="kpi_code"><option value="NRR">NRR</option><option value="RETENTION">Retention</option><option value="CHURN">Churn</option><option value="CSAT">CSAT</option><option value="RENEWAL_RATE">Renewal rate</option><option value="ESCALATIONS">Open escalations</option></select></div>
          <div class="row g-2 mb-2">
            <div class="col"><input class="form-control" type="date" name="period_start" value="<?= e($periodStart) ?>" required></div>
            <div class="col"><input class="form-control" type="date" name="period_end" value="<?= e($periodEnd) ?>" required></div>
          </div>
          <div class="mb-2"><input class="form-control" name="actual" placeholder="Actual" required></div>
          <div class="mb-2"><textarea class="form-control" name="corrective_action" rows="2" placeholder="Corrective action if off target"></textarea></div>
          <button class="btn btn-outline-secondary">Save actual</button>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>
