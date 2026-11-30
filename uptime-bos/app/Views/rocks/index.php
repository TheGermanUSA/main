<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach ($rocks as $rock): ?>
      <?php $width = max(0, min(100, (float) $rock['percent_complete'])); ?>
      <section class="panel mb-3">
        <div class="d-flex justify-content-between">
          <div>
            <a class="fw-semibold" href="<?= e(url('/rocks/' . $rock['id'])) ?>"><?= e($rock['title']) ?></a>
            <div class="muted"><?= e($rock['quarter']) ?> · <?= e($rock['owner_name'] ?? 'Unassigned') ?> · <?= $rock['company_level'] ? 'Company' : e($rock['department_name'] ?? 'Department') ?></div>
          </div>
          <div><?= e(number_format($width, 0)) ?>% · <?= e(str_replace('_', ' ', (string) $rock['status'])) ?></div>
        </div>
        <div class="rock-track mt-2"><div class="rock-fill <?= $rock['status'] === 'off_track' ? 'off' : '' ?>" style="width: <?= e((string) $width) ?>%"></div></div>
      </section>
    <?php endforeach; ?>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-4">
    <section class="panel">
      <h2 class="section-title">New rock</h2>
      <form method="post" action="<?= e(url('/rocks')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control" name="title" placeholder="Title" required></div>
        <div class="mb-2"><textarea class="form-control" name="description" rows="2" placeholder="Description"></textarea></div>
        <div class="row g-2 mb-2">
          <div class="col"><input class="form-control" name="quarter" placeholder="2026-Q4" required></div>
          <div class="col"><input class="form-control" name="percent_complete" placeholder="Percent" required></div>
        </div>
        <div class="mb-2"><select class="form-select" name="status"><option value="on_track">On track</option><option value="off_track">Off track</option><option value="not_started">Not started</option><option value="complete">Complete</option></select></div>
        <div class="mb-2"><input class="form-control" type="date" name="due_date"></div>
        <div class="mb-2"><select class="form-select" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="company_level" id="company_level"><label class="form-check-label" for="company_level">Company rock</label></div>
        <button class="btn btn-ink">Create rock</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
