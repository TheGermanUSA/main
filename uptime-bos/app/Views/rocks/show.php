<?php $width = max(0, min(100, (float) $rock['percent_complete'])); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <section class="panel mb-3">
      <div class="muted"><?= e($rock['quarter']) ?> · <?= e($rock['owner_name'] ?? 'Unassigned') ?></div>
      <h1 class="h4"><?= e($rock['title']) ?></h1>
      <p><?= nl2br(e($rock['description'] ?? '')) ?></p>
      <div class="rock-track mb-2"><div class="rock-fill" style="width: <?= e((string) $width) ?>%"></div></div>
      <div><?= e(number_format($width, 0)) ?>% · <?= e(str_replace('_', ' ', (string) $rock['status'])) ?></div>
    </section>
    <section class="panel">
      <h2 class="section-title">Milestones</h2>
      <?php foreach ($milestones as $milestone): ?>
        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
          <div>
            <div class="<?= (int) $milestone['done'] === 1 ? 'text-decoration-line-through' : '' ?>"><?= e($milestone['title']) ?></div>
            <div class="muted"><?= e($milestone['due_date'] ?? '') ?></div>
          </div>
          <?php if ($canEdit): ?>
            <form method="post" action="<?= e(url('/milestones/' . $milestone['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= (int) $milestone['done'] === 1 ? 'Reopen' : 'Done' ?></button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/rocks/' . $rock['id'] . '/milestones')) ?>" class="row g-2 mt-3">
          <?= csrf_field() ?>
          <div class="col-7"><input class="form-control" name="title" placeholder="New milestone" required></div>
          <div class="col-3"><input class="form-control" type="date" name="due_date"></div>
          <div class="col-2"><button class="btn btn-ink w-100">Add</button></div>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-5">
    <section class="panel">
      <h2 class="section-title">Update rock</h2>
      <form method="post" action="<?= e(url('/rocks/' . $rock['id'])) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control" name="title" value="<?= e($rock['title']) ?>" required></div>
        <div class="mb-2"><textarea class="form-control" name="description" rows="3"><?= e($rock['description'] ?? '') ?></textarea></div>
        <div class="row g-2 mb-2">
          <div class="col"><input class="form-control" name="quarter" value="<?= e($rock['quarter']) ?>" required></div>
          <div class="col"><input class="form-control" name="percent_complete" value="<?= e((string) $rock['percent_complete']) ?>" required></div>
        </div>
        <div class="mb-2"><select class="form-select" name="status"><?php foreach (['on_track'=>'On track','off_track'=>'Off track','not_started'=>'Not started','complete'=>'Complete'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $rock['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><input class="form-control" type="date" name="due_date" value="<?= e($rock['due_date'] ?? '') ?>"></div>
        <div class="mb-2"><select class="form-select" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>" <?= (int) $rock['department_id'] === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>" <?= (int) $rock['owner_user_id'] === (int) $owner['id'] ? 'selected' : '' ?>><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="company_level" id="company_level" <?= (int) $rock['company_level'] === 1 ? 'checked' : '' ?>><label class="form-check-label" for="company_level">Company rock</label></div>
        <button class="btn btn-ink">Save rock</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
