<div class="row g-3">
  <div class="col-lg-5">
    <section class="panel mb-3">
      <h2 class="section-title">Sources</h2>
      <?php foreach ($sources as $source): ?>
        <div class="border-bottom py-2">
          <strong><?= e($source['name']) ?></strong>
          <div class="muted"><?= e($source['connector']) ?> · <?= (int) $source['active'] === 1 ? 'active' : 'inactive' ?></div>
          <form method="post" action="<?= e(url('/admin/integrations/' . $source['id'] . '/test')) ?>" class="mt-1"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Test</button></form>
        </div>
      <?php endforeach; ?>
      <?php if (!$sources): ?><p class="muted">No sources yet.</p><?php endif; ?>
    </section>
    <section class="panel">
      <h2 class="section-title">Configure a source</h2>
      <p class="muted">Autotask, Datto RMM, Halo PSA, CRM, accounting, and HR are stubs. They do not call vendor APIs. A saved URL or key stays in this database and is never sent. CSV files are stored under storage/imports on this server.</p>
      <form method="post" action="<?= e(url('/admin/integrations')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control" name="name" placeholder="Source name" required></div>
        <div class="mb-2"><select class="form-select" name="connector"><?php foreach ($connectors as $connector): ?><option value="<?= e($connector->code()) ?>"><?= e($connector->label()) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><input class="form-control" name="base_url" placeholder="Base URL (stored, not called)"></div>
        <div class="mb-2"><input class="form-control" name="account" placeholder="Account"></div>
        <div class="mb-2"><input class="form-control" name="api_key" placeholder="API key (optional, stored locally)"></div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="active" checked id="active"><label for="active">Active</label></div>
        <button class="btn btn-ink">Save source</button>
      </form>
    </section>
  </div>
  <div class="col-lg-7">
    <section class="panel mb-3">
      <h2 class="section-title">Upload CSV</h2>
      <p class="muted">Header: kpi_code, period_start, period_end, actual, notes, corrective_action</p>
      <form method="post" action="<?= e(url('/admin/import')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="mb-2"><select class="form-select" name="source_id" required><?php foreach ($sources as $source): ?><option value="<?= e((string) $source['id']) ?>"><?= e($source['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><input class="form-control" type="file" name="csv" accept=".csv,text/csv" required></div>
        <button class="btn btn-ink">Import</button>
      </form>
    </section>
    <section class="panel">
      <h2 class="section-title">Import log</h2>
      <?php foreach ($batches as $batch): ?>
        <details class="mb-2">
          <summary><?= e($batch['created_at']) ?> · <?= e($batch['filename'] ?? '') ?> · <?= e($batch['status']) ?> · <?= e((string) $batch['inserted_count']) ?> saved / <?= e((string) $batch['error_count']) ?> errors</summary>
          <pre class="mt-2 small"><?= e($batch['log_text'] ?? '') ?></pre>
        </details>
      <?php endforeach; ?>
      <?php if (!$batches): ?><p class="muted mb-0">No imports yet.</p><?php endif; ?>
    </section>
  </div>
</div>
