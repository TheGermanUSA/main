<?php if ($goals): ?>
  <section class="panel mb-3"><h2 class="section-title">Your goals</h2><?php foreach ($goals as $goal): ?><div><?= e($goal['title']) ?> <span class="muted"><?= e($goal['target_value'] ?? '') ?></span></div><?php endforeach; ?></section>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-6">
    <section class="panel">
      <h2 class="section-title">Issues</h2>
      <?php foreach ($issues as $issue): ?>
        <div class="border-bottom py-2">
          <div class="d-flex justify-content-between"><strong><?= e($issue['title']) ?></strong><span class="muted"><?= e($issue['priority']) ?> · <?= e($issue['status']) ?></span></div>
          <div class="muted"><?= e($issue['owner_name'] ?? 'Unassigned') ?><?= $issue['department_name'] ? ' · ' . e($issue['department_name']) : '' ?></div>
          <?php if ($issue['description']): ?><div class="small"><?= nl2br(e((string) $issue['description'])) ?></div><?php endif; ?>
          <?php if ($canEdit && in_array($issue['status'], ['open', 'discussing'], true)): ?>
            <form method="post" action="<?= e(url('/issues/' . $issue['id'])) ?>" class="mt-2">
              <?= csrf_field() ?>
              <textarea class="form-control form-control-sm mb-1" name="discussed_notes" rows="2" placeholder="Discuss"><?= e($issue['discussed_notes'] ?? '') ?></textarea>
              <textarea class="form-control form-control-sm mb-1" name="solution" rows="2" placeholder="Solve"><?= e($issue['solution'] ?? '') ?></textarea>
              <div class="d-flex gap-2">
                <select class="form-select form-select-sm" name="status"><option value="open">Open</option><option value="discussing">Discussing</option><option value="solved">Solved</option><option value="dropped">Dropped</option></select>
                <select class="form-select form-select-sm" name="priority"><?php foreach (['low','medium','high'] as $priority): ?><option <?= $issue['priority'] === $priority ? 'selected' : '' ?>><?= e($priority) ?></option><?php endforeach; ?></select>
                <button class="btn btn-sm btn-outline-secondary">Save</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$issues): ?><p class="muted">No issues in your scope.</p><?php endif; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/issues')) ?>" class="mt-3">
          <?= csrf_field() ?>
          <h3 class="h6">Open an issue</h3>
          <input class="form-control mb-2" name="title" placeholder="Title" required>
          <textarea class="form-control mb-2" name="description" rows="2" placeholder="Identify"></textarea>
          <div class="row g-2">
            <div class="col"><select class="form-select" name="priority"><option>medium</option><option>high</option><option>low</option></select></div>
            <div class="col"><select class="form-select" name="owner_user_id"><option value="">Owner</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
          </div>
          <div class="mt-2"><select class="form-select" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
          <button class="btn btn-ink mt-2">Open issue</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel">
      <h2 class="section-title">To-dos</h2>
      <?php foreach ($todos as $todo): ?>
        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
          <div>
            <div class="<?= $todo['status'] === 'done' ? 'text-decoration-line-through' : '' ?>"><?= e($todo['title']) ?></div>
            <div class="muted"><?= e($todo['assignee_name'] ?? 'Unassigned') ?> · <?= e($todo['due_date'] ?? 'No date') ?> · <?= e($todo['status']) ?></div>
          </div>
          <?php if ($canComplete && $todo['status'] === 'open' && ($canEdit || (int) $todo['assignee_user_id'] === (int) $currentUser['id'])): ?>
            <form method="post" action="<?= e(url('/todos/' . $todo['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="done"><button class="btn btn-sm btn-outline-secondary">Done</button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$todos): ?><p class="muted">No to-dos in your scope.</p><?php endif; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/todos')) ?>" class="mt-3">
          <?= csrf_field() ?>
          <h3 class="h6">Assign a to-do</h3>
          <input class="form-control mb-2" name="title" placeholder="Title" required>
          <textarea class="form-control mb-2" name="description" rows="2"></textarea>
          <div class="row g-2">
            <div class="col"><select class="form-select" name="assignee_user_id"><option value="">Assignee</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col"><input class="form-control" type="date" name="due_date"></div>
          </div>
          <div class="mt-2"><select class="form-select" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
          <button class="btn btn-ink mt-2">Assign</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</div>
