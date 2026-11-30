<div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
  <form method="get" class="d-flex gap-2">
    <select class="form-select" name="category" onchange="this.form.submit()">
      <option value="">All categories</option>
      <?php foreach (['finance' => 'Finance', 'sales' => 'Sales', 'customer' => 'Customer', 'service' => 'Service', 'people' => 'People', 'company' => 'Company'] as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $category === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/kpis/export.csv')) ?>">Export CSV</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/kpis/export.xlsx')) ?>">Export Excel</a>
    <?php if ($canManage): ?><a class="btn btn-ink btn-sm" href="<?= e(url('/kpis/new')) ?>">New KPI</a><?php endif; ?>
  </div>
</div>
<?php if ($pending): ?>
  <div class="panel mb-3">
    <h2 class="section-title">Waiting on this period</h2>
    <?php foreach ($pending as $kpi): ?>
      <a class="me-3" href="<?= e(url('/kpis/' . $kpi['id'])) ?>"><?= e($kpi['name']) ?></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<section class="panel">
  <?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $kpis]); ?>
</section>
