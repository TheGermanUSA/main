<div class="stat-grid mb-3">
  <div class="hero-card"><div class="label">Open pipeline</div><div class="value"><?= money_value($pipelineAmount, true) ?></div></div>
  <div class="hero-card"><div class="label">Weighted pipeline</div><div class="value"><?= money_value($weighted, true) ?></div></div>
  <div class="hero-card"><div class="label">Open MRR</div><div class="value"><?= money_value($openMrr, true) ?></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-8">
    <section class="panel mb-3">
      <h2 class="section-title">Pipeline</h2>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Deal</th><th>Stage</th><th class="num">Amount</th><th class="num">MRR</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($deals as $deal): ?>
            <tr>
              <td><?= e($deal['name']) ?><div class="muted"><?= e($deal['customer_name'] ?? '') ?> · <?= e($deal['owner_name'] ?? '') ?></div></td>
              <td><?= e($deal['stage']) ?></td>
              <td class="num"><?= money_value($deal['amount']) ?></td>
              <td class="num"><?= money_value($deal['mrr_amount']) ?></td>
              <td>
                <?php if ($canEdit): ?>
                  <form method="post" action="<?= e(url('/sales/deals/' . $deal['id'])) ?>" class="d-flex gap-1">
                    <?= csrf_field() ?>
                    <select class="form-select form-select-sm" name="stage">
                      <?php foreach (['lead','qualified','proposal','negotiation','won','lost'] as $stage): ?>
                        <option <?= $deal['stage'] === $stage ? 'selected' : '' ?>><?= e($stage) ?></option>
                      <?php endforeach; ?>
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
        <h2 class="section-title">Add deal</h2>
        <form method="post" action="<?= e(url('/sales/deals')) ?>">
          <?= csrf_field() ?>
          <div class="mb-2"><input class="form-control" name="name" placeholder="Deal name" required></div>
          <div class="mb-2"><input class="form-control" name="customer_name" placeholder="Customer"></div>
          <div class="mb-2"><select class="form-select" name="stage"><option>lead</option><option>qualified</option><option>proposal</option><option>negotiation</option><option>won</option><option>lost</option></select></div>
          <div class="row g-2 mb-2">
            <div class="col"><input class="form-control" name="amount" placeholder="Amount" required></div>
            <div class="col"><input class="form-control" name="mrr_amount" placeholder="MRR"></div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col"><input class="form-control" name="probability" placeholder="Win %"></div>
            <div class="col"><input class="form-control" type="date" name="expected_close"></div>
          </div>
          <div class="mb-2"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
          <button class="btn btn-ink">Add deal</button>
        </form>
      </section>
      <section class="panel">
        <h2 class="section-title">Enter a sales actual</h2>
        <form method="post" action="<?= e(url('/sales/actuals')) ?>">
          <?= csrf_field() ?>
          <div class="mb-2"><select class="form-select" name="kpi_code"><option value="NEW_MRR">New MRR</option><option value="BOOKINGS">Bookings</option><option value="WIN_RATE">Win rate</option><option value="PIPELINE">Pipeline</option></select></div>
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
