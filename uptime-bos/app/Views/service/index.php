<div class="row g-3">
  <div class="col-lg-7">
    <section class="panel mb-3"><h2 class="section-title">Service scorecard</h2><?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?></section>
    <section class="panel">
      <h2 class="section-title">Recent Monday packs</h2>
      <div class="table-responsive">
        <table class="table table-sm">
          <thead><tr><th>Week</th><th class="num">SLA</th><th class="num">First response</th><th class="num">Resolved</th><th class="num">Backlog</th><th class="num">Utilization</th></tr></thead>
          <tbody>
          <?php foreach ($snapshots as $row): ?>
            <tr>
              <td><?= e($row['period_start']) ?></td>
              <td class="num"><?= e($row['sla_pct']) ?>%</td>
              <td class="num"><?= e($row['first_response_minutes']) ?></td>
              <td class="num"><?= e($row['tickets_resolved']) ?></td>
              <td class="num"><?= e($row['backlog']) ?></td>
              <td class="num"><?= e($row['utilization_pct']) ?>%</td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$snapshots): ?><tr><td colspan="6" class="muted">No packs yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <div class="col-lg-5">
    <?php if ($canEdit): ?>
      <section class="panel">
        <h2 class="section-title">Monday data entry</h2>
        <p class="muted">SLA, first response, tickets resolved, backlog, and utilization. A corrective note is required if any metric is Watch or Off track.</p>
        <form method="post" action="<?= e(url('/service/entry')) ?>">
          <?= csrf_field() ?>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Week start</label><input class="form-control" type="date" name="period_start" value="<?= e($periodStart) ?>" required></div>
            <div class="col-6"><label class="form-label">Week end</label><input class="form-control" type="date" name="period_end" value="<?= e($periodEnd) ?>" required></div>
            <div class="col-6"><label class="form-label">SLA %</label><input class="form-control" name="sla_pct" required></div>
            <div class="col-6"><label class="form-label">First response (min)</label><input class="form-control" name="first_response_minutes" required></div>
            <div class="col-6"><label class="form-label">Tickets resolved</label><input class="form-control" name="tickets_resolved" required></div>
            <div class="col-6"><label class="form-label">Backlog</label><input class="form-control" name="backlog" required></div>
            <div class="col-6"><label class="form-label">Utilization %</label><input class="form-control" name="utilization_pct" required></div>
            <div class="col-6"><label class="form-label">MTTR (min)</label><input class="form-control" name="mttr_minutes"></div>
            <div class="col-12"><label class="form-label">Corrective note</label><textarea class="form-control" name="notes" rows="3"></textarea></div>
          </div>
          <button class="btn btn-ink mt-3">Submit Monday pack</button>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>
