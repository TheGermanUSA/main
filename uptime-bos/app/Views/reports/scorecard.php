<p class="muted">Printed <?= e($printedAt) ?>. Illustrative sample data when the banner is present.</p>
<h2 class="h5">Scorecard</h2>
<?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $scorecard]); ?>
<h2 class="h5 mt-4">Rocks</h2>
<?php foreach ($rocks as $rock): ?>
  <div class="d-flex justify-content-between"><span><?= e($rock['title']) ?></span><span><?= e(number_format((float) $rock['percent_complete'], 0)) ?>% · <?= e($rock['owner_name'] ?? '') ?></span></div>
<?php endforeach; ?>
