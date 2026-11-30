<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach ($meetings as $meeting): ?>
      <a class="panel d-block mb-3 text-decoration-none text-reset" href="<?= e(url('/meetings/' . $meeting['id'])) ?>">
        <div class="d-flex justify-content-between">
          <strong><?= e($meeting['title']) ?></strong>
          <span class="status-pill status-neutral"><?= e(str_replace('_', ' ', (string) $meeting['status'])) ?></span>
        </div>
        <div class="muted"><?= e($meeting['scheduled_at']) ?> · <?= e($meeting['facilitator_name'] ?? 'No facilitator') ?> · <?= e($meeting['meeting_type']) ?></div>
        <?php if ($meeting['rating'] !== null): ?><div class="mt-1">Rating <?= e($meeting['rating']) ?> / 10</div><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if (!$meetings): ?><p class="muted">No meetings in your scope.</p><?php endif; ?>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-lg-4">
    <section class="panel">
      <h2 class="section-title">Schedule a meeting</h2>
      <p class="muted">Open to-dos and unresolved issues are carried in automatically.</p>
      <form method="post" action="<?= e(url('/meetings')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control" name="title" placeholder="Title" required></div>
        <div class="mb-2"><select class="form-select" name="meeting_type"><option value="level10">Level 10</option><option value="departmental">Departmental</option><option value="board">Board</option></select></div>
        <div class="mb-2"><input class="form-control" type="datetime-local" name="scheduled_at" required></div>
        <div class="mb-2"><select class="form-select" name="department_id"><option value="">Company</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><select class="form-select" name="facilitator_user_id"><option value="">Facilitator</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Attendees</label><select class="form-select" name="attendee_ids[]" multiple size="6"><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-ink">Create meeting</button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
