<section class="panel mb-3">
  <div class="muted"><?= e($acquisition['target_company']) ?> · close <?= e($acquisition['close_date'] ?? '—') ?></div>
  <h1 class="h4"><?= e($acquisition['name']) ?></h1>
  <p><?= nl2br(e($acquisition['notes'] ?? '')) ?></p>
  <div>Synergy realized <?= money_value($acquisition['synergy_realized']) ?> of target <?= money_value($acquisition['synergy_target']) ?></div>
</section>
<div class="row g-3">
  <div class="col-lg-7">
    <section class="panel">
      <h2 class="section-title">Integration milestones</h2>
      <?php foreach ($milestones as $milestone): ?>
        <?php $width = max(0, min(100, (float) $milestone['percent_complete'])); ?>
        <div class="mb-3">
          <div class="d-flex justify-content-between"><span><?= e($milestone['title']) ?></span><span><?= e(number_format($width, 0)) ?>% · <?= e(str_replace('_', ' ', (string) $milestone['status'])) ?></span></div>
          <div class="muted"><?= e($milestone['owner_name'] ?? '') ?> <?= e($milestone['due_date'] ?? '') ?></div>
          <div class="rock-track"><div class="rock-fill" style="width: <?= e((string) $width) ?>%"></div></div>
        </div>
      <?php endforeach; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/acquisitions/' . $acquisition['id'] . '/milestones')) ?>" class="row g-2">
          <?= csrf_field() ?>
          <div class="col-12"><input class="form-control" name="title" placeholder="Milestone" required></div>
          <div class="col-4"><input class="form-control" name="percent_complete" placeholder="%" required></div>
          <div class="col-4"><select class="form-select" name="status"><option value="not_started">Not started</option><option value="in_progress">In progress</option><option value="complete">Complete</option><option value="blocked">Blocked</option></select></div>
          <div class="col-4"><input class="form-control" type="date" name="due_date"></div>
          <div class="col-12"><button class="btn btn-ink">Add milestone</button></div>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-5">
    <section class="panel">
      <h2 class="section-title">Update</h2>
      <form method="post" action="<?= e(url('/acquisitions/' . $acquisition['id'])) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><select class="form-select" name="status"><?php foreach (['prospect','diligence','signed','integrating','complete'] as $status): ?><option <?= $acquisition['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></div>
        <div class="row g-2 mb-2"><div class="col"><input class="form-control" name="synergy_target" value="<?= e((string) ($acquisition['synergy_target'] ?? '')) ?>"></div><div class="col"><input class="form-control" name="synergy_realized" value="<?= e((string) ($acquisition['synergy_realized'] ?? '')) ?>"></div></div>
        <div class="mb-2"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>" <?= (int) $acquisition['owner_user_id'] === (int) $owner['id'] ? 'selected' : '' ?>><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><textarea class="form-control" name="notes" rows="3"><?= e($acquisition['notes'] ?? '') ?></textarea></div>
        <button class="btn btn-ink">Save</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
