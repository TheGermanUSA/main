<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach ($acquisitions as $row): ?>
      <a class="panel d-block mb-3 text-decoration-none text-reset" href="<?= e(url('/acquisitions/' . $row['id'])) ?>">
        <div class="d-flex justify-content-between"><strong><?= e($row['name']) ?></strong><span class="muted"><?= e($row['status']) ?></span></div>
        <div class="muted"><?= e($row['target_company']) ?> · <?= e($row['owner_name'] ?? 'Unassigned') ?></div>
        <div class="mt-1">Synergy <?= money_value($row['synergy_realized'], true) ?> of <?= money_value($row['synergy_target'], true) ?><?= $row['milestone_avg'] !== null ? ' · milestones ' . e((string) $row['milestone_avg']) . '%' : '' ?></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-4">
    <section class="panel">
      <h2 class="section-title">Add acquisition</h2>
      <form method="post" action="<?= e(url('/acquisitions')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control" name="name" placeholder="Program name" required></div>
        <div class="mb-2"><input class="form-control" name="target_company" placeholder="Target company" required></div>
        <div class="mb-2"><select class="form-select" name="status"><option>prospect</option><option>diligence</option><option>signed</option><option selected>integrating</option><option>complete</option></select></div>
        <div class="mb-2"><input class="form-control" type="date" name="close_date"></div>
        <div class="row g-2 mb-2"><div class="col"><input class="form-control" name="synergy_target" placeholder="Synergy target"></div><div class="col"><input class="form-control" name="synergy_realized" placeholder="Realized"></div></div>
        <div class="mb-2"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><textarea class="form-control" name="notes" rows="2"></textarea></div>
        <button class="btn btn-ink">Add</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
