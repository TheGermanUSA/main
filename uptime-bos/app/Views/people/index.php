<div class="row g-3">
  <div class="col-lg-7">
    <section class="panel mb-3"><h2 class="section-title">People scorecard</h2><?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?></section>
    <section class="panel">
      <h2 class="section-title">Snapshots</h2>
      <table class="table table-sm"><thead><tr><th>Period</th><th class="num">Headcount</th><th class="num">Hires</th><th class="num">Exits</th><th class="num">Open reqs</th><th class="num">Turnover</th></tr></thead>
        <tbody>
        <?php foreach ($snapshots as $row): ?>
          <tr>
            <td><?= e($row['period_start']) ?></td>
            <td class="num"><?= e($row['headcount']) ?></td>
            <td class="num"><?= e($row['hires']) ?></td>
            <td class="num"><?= e($row['terminations']) ?></td>
            <td class="num"><?= e($row['open_reqs']) ?></td>
            <td class="num"><?= e($row['turnover_pct']) ?>%</td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-5">
    <section class="panel">
      <h2 class="section-title">Monthly people entry</h2>
      <form method="post" action="<?= e(url('/people/entry')) ?>">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-6"><label class="form-label">Start</label><input class="form-control" type="date" name="period_start" value="<?= e($periodStart) ?>" required></div>
          <div class="col-6"><label class="form-label">End</label><input class="form-control" type="date" name="period_end" value="<?= e($periodEnd) ?>" required></div>
          <div class="col-6"><label class="form-label">Headcount</label><input class="form-control" name="headcount" required></div>
          <div class="col-6"><label class="form-label">Turnover %</label><input class="form-control" name="turnover_pct" required></div>
          <div class="col-4"><label class="form-label">Hires</label><input class="form-control" name="hires" value="0"></div>
          <div class="col-4"><label class="form-label">Exits</label><input class="form-control" name="terminations" value="0"></div>
          <div class="col-4"><label class="form-label">Open reqs</label><input class="form-control" name="open_reqs" required></div>
          <div class="col-12"><label class="form-label">Time to fill (days)</label><input class="form-control" name="time_to_fill_days"></div>
          <div class="col-12"><label class="form-label">Corrective note</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
        </div>
        <button class="btn btn-ink mt-3">Save snapshot</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
