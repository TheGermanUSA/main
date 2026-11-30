<div class="row g-3">
  <div class="col-lg-5">
    <section class="panel mb-3">
      <div class="muted"><?= e($kpi['code']) ?> · <?= e($kpi['frequency']) ?> · <?= e(\App\Domain\Format::unitLabel((string) $kpi['unit'])) ?></div>
      <h1 class="h4"><?= e($kpi['name']) ?></h1>
      <p><?= e($kpi['description'] ?? '') ?></p>
      <p class="muted"><?= e(\App\Domain\Format::thresholdText($kpi)) ?></p>
      <div>Owner: <?= e($kpi['owner_name'] ?? 'Unassigned') ?></div>
      <div>Department: <?= e($kpi['department_name'] ?? 'Company') ?></div>
      <?php if ($canManage): ?>
        <form method="post" action="<?= e(url('/kpis/' . $kpi['id'] . '/deactivate')) ?>" class="mt-3" onsubmit="return confirm('Deactivate this KPI? History is kept.');">
          <?= csrf_field() ?>
          <button class="btn btn-sm btn-outline-danger">Deactivate</button>
        </form>
      <?php endif; ?>
    </section>
    <?php if ($canEnter): ?>
      <section class="panel">
        <h2 class="section-title">Enter actual</h2>
        <form method="post" action="<?= e(url('/kpis/' . $kpi['id'] . '/measurements')) ?>">
          <?= csrf_field() ?>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Period start</label><input class="form-control" type="date" name="period_start" value="<?= e($periodStart) ?>" required></div>
            <div class="col-6"><label class="form-label">Period end</label><input class="form-control" type="date" name="period_end" value="<?= e($periodEnd) ?>" required></div>
            <div class="col-6"><label class="form-label">Actual</label><input class="form-control" name="actual" required></div>
            <div class="col-6"><label class="form-label">Target override</label><input class="form-control" name="target_value" placeholder="Optional"></div>
            <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
            <div class="col-12"><label class="form-label">Corrective action</label><textarea class="form-control" name="corrective_action" rows="2" placeholder="Required when the result is Watch or Off track"></textarea></div>
          </div>
          <button class="btn btn-ink mt-3">Save measurement</button>
        </form>
      </section>
    <?php endif; ?>
  </div>
  <div class="col-lg-7">
    <section class="panel mb-3">
      <h2 class="section-title">History</h2>
      <div class="chart-box mb-3"><canvas id="kpiChart" data-config="kpiChartData"></canvas></div>
      <script type="application/json" id="kpiChartData"><?= json_script($chart) ?></script>
      <div class="table-responsive">
        <table class="table table-sm">
          <thead><tr><th>Period</th><th class="num">Actual</th><th class="num">Target</th><th>Status</th><th>Current</th><th>Corrective action</th></tr></thead>
          <tbody>
          <?php foreach ($history as $row): ?>
            <tr>
              <td><?= e(\App\Domain\Periods::label((string) $row['period_start'], (string) $row['period_end'])) ?></td>
              <td class="num"><?= measure_value($row['actual_value'], (string) $kpi['unit']) ?></td>
              <td class="num"><?= measure_value($row['target_value'], (string) $kpi['unit']) ?></td>
              <td><?= status_pill((string) $row['status']) ?></td>
              <td><?= (int) $row['is_current'] === 1 ? 'Yes' : 'Revised' ?></td>
              <td><?= e($row['corrective_action'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <section class="panel">
      <h2 class="section-title">Comments</h2>
      <?php foreach ($comments as $comment): ?>
        <div class="mb-2"><strong><?= e($comment['author_name']) ?></strong> <span class="muted"><?= e($comment['created_at']) ?></span><div><?= nl2br(e($comment['body'])) ?></div></div>
      <?php endforeach; ?>
      <?php if ((int) ($currentUser['is_read_only'] ?? 0) !== 1): ?>
        <form method="post" action="<?= e(url('/kpis/' . $kpi['id'] . '/comments')) ?>" class="mt-3">
          <?= csrf_field() ?>
          <textarea class="form-control mb-2" name="body" rows="2" required></textarea>
          <button class="btn btn-outline-secondary btn-sm">Add comment</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</div>
