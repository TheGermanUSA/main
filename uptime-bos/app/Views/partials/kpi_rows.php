<div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead>
      <tr>
        <th>KPI</th>
        <th>Period</th>
        <th class="num">Actual</th>
        <th class="num">Target</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($kpis as $kpi): ?>
      <tr>
        <td>
          <a href="<?= e(url('/kpis/' . $kpi['id'])) ?>"><?= e($kpi['name']) ?></a>
          <div class="muted"><?= e($kpi['department_name'] ?? $kpi['category']) ?> · <?= e($kpi['frequency']) ?></div>
        </td>
        <td><?= $kpi['measured_start'] ? e(\App\Domain\Periods::label((string) $kpi['measured_start'], (string) $kpi['measured_end'])) : '—' ?></td>
        <td class="num"><?= measure_value($kpi['actual_value'] ?? null, (string) $kpi['unit'], true) ?></td>
        <td class="num"><?= measure_value($kpi['measured_target'] ?? $kpi['default_target'] ?? null, (string) $kpi['unit'], true) ?></td>
        <td><?= status_pill($kpi['status'] ?? null) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$kpis): ?>
      <tr><td colspan="5" class="muted">No KPIs in this view.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
