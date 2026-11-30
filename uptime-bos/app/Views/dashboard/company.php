<?php
$growth = $finance['revenue_growth'];
$ebitdaDelta = $finance['ebitda_vs_budget'];
$nrrStatus = $nrr['status'] ?? null;
$retentionStatus = $retention['status'] ?? null;
?>
<div class="hero-grid mb-3">
  <div class="hero-card">
    <div class="label">Revenue YTD</div>
    <div class="value"><?= money_value($finance['revenue'], true) ?></div>
    <div class="delta <?= ($growth ?? 0) >= 0 ? 'up' : 'down' ?>">
      <?= $growth === null ? '—' : e(\App\Domain\Format::signedPercent((float) $growth)) ?> vs prior year
    </div>
    <div class="mt-2"><?= status_pill($growthStatus) ?></div>
  </div>
  <div class="hero-card">
    <div class="label">Adjusted EBITDA</div>
    <div class="value"><?= money_value($finance['ebitda'], true) ?></div>
    <div class="delta <?= ($ebitdaDelta ?? 0) >= 0 ? 'up' : 'down' ?>">
      <?= $ebitdaDelta === null ? '—' : e(\App\Domain\Format::signedPercent((float) $ebitdaDelta)) ?> vs budget
    </div>
    <div class="muted mt-2">Margin <?= $finance['margin'] === null ? '—' : e(number_format((float) $finance['margin'], 1)) . '%' ?></div>
  </div>
  <div class="hero-card">
    <div class="label">Net revenue retention</div>
    <div class="value"><?= measure_value($nrr['actual_value'] ?? null, 'percent') ?></div>
    <div class="mt-2"><?= ($nrrStatus === 'green') ? '<span class="status-pill status-good">On target</span>' : status_pill($nrrStatus) ?></div>
  </div>
  <div class="hero-card">
    <div class="label">Customer retention</div>
    <div class="value"><?= measure_value($retention['actual_value'] ?? null, 'percent') ?></div>
    <div class="mt-2"><?= ($retentionStatus === 'green') ? '<span class="status-pill status-good">On target</span>' : status_pill($retentionStatus) ?></div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <section class="panel h-100">
      <div class="d-flex justify-content-between align-items-center">
        <h2 class="section-title">Company scorecard</h2>
        <a class="btn btn-sm btn-outline-secondary no-print" href="<?= e(url('/reports/scorecard')) ?>">Print / PDF</a>
      </div>
      <?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $scorecard]); ?>
    </section>
  </div>
  <div class="col-lg-4">
    <section class="panel h-100">
      <h2 class="section-title">Scorecard mix</h2>
      <div class="chart-box"><canvas id="statusChart" data-config="statusChartData"></canvas></div>
      <script type="application/json" id="statusChartData"><?= json_script($statusChart) ?></script>
    </section>
  </div>
  <div class="col-lg-7">
    <section class="panel">
      <h2 class="section-title">Revenue trend</h2>
      <div class="chart-box"><canvas id="revenueChart" data-config="revenueChartData"></canvas></div>
      <script type="application/json" id="revenueChartData"><?= json_script($revenueChart) ?></script>
    </section>
  </div>
  <div class="col-lg-5">
    <section class="panel h-100">
      <h2 class="section-title">Quarterly rocks</h2>
      <?php foreach ($rocks as $rock): ?>
        <?php $width = max(0, min(100, (float) $rock['percent_complete'])); ?>
        <div class="mb-3">
          <div class="d-flex justify-content-between">
            <a href="<?= e(url('/rocks/' . $rock['id'])) ?>"><?= e($rock['title']) ?></a>
            <strong><?= e(number_format($width, 0)) ?>%</strong>
          </div>
          <div class="muted mb-1"><?= e($rock['owner_name'] ?? 'Unassigned') ?></div>
          <div class="rock-track"><div class="rock-fill <?= $rock['status'] === 'off_track' ? 'off' : '' ?>" style="width: <?= e((string) $width) ?>%"></div></div>
        </div>
      <?php endforeach; ?>
      <?php if ($meeting): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/meetings/' . $meeting['id'])) ?>">Next Level 10: <?= e($meeting['title']) ?></a>
      <?php endif; ?>
    </section>
  </div>
</div>
