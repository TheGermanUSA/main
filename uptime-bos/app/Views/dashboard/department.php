<p class="muted">Department operating view. Enter this period's actuals from the scorecard or the department form.</p>
<?php if ($pending): ?>
  <section class="panel mb-3">
    <h2 class="section-title">Needs entry</h2>
    <ul class="mb-0">
      <?php foreach ($pending as $kpi): ?>
        <li><a href="<?= e(url('/kpis/' . $kpi['id'])) ?>"><?= e($kpi['name']) ?></a>
          <span class="muted"><?= e($kpi['due_start']) ?> to <?= e($kpi['due_end']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-7">
    <section class="panel">
      <h2 class="section-title">Department KPIs</h2>
      <?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?>
    </section>
  </div>
  <div class="col-lg-5">
    <section class="panel mb-3">
      <h2 class="section-title">Rocks</h2>
      <?php foreach ($rocks as $rock): ?>
        <?php $width = max(0, min(100, (float) $rock['percent_complete'])); ?>
        <div class="mb-3">
          <div class="d-flex justify-content-between"><a href="<?= e(url('/rocks/' . $rock['id'])) ?>"><?= e($rock['title']) ?></a><span><?= e(number_format($width, 0)) ?>%</span></div>
          <div class="rock-track"><div class="rock-fill" style="width: <?= e((string) $width) ?>%"></div></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$rocks): ?><p class="muted mb-0">No rocks in your scope.</p><?php endif; ?>
    </section>
    <section class="panel">
      <h2 class="section-title">Open issues</h2>
      <?php foreach ($issues as $issue): ?>
        <div class="mb-2"><?= status_pill($issue['priority'] === 'high' ? 'red' : ($issue['priority'] === 'medium' ? 'yellow' : 'green')) ?> <?= e($issue['title']) ?></div>
      <?php endforeach; ?>
      <?php if (!$issues): ?><p class="muted mb-0">No open issues.</p><?php endif; ?>
    </section>
  </div>
</div>
