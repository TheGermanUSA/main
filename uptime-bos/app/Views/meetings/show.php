<div class="d-flex justify-content-between align-items-start mb-3">
  <div>
    <div class="muted"><?= e($meeting['scheduled_at']) ?> · <?= e($meeting['facilitator_name'] ?? '') ?> · <?= e($meeting['meeting_type']) ?></div>
    <h1 class="h4 mb-0"><?= e($meeting['title']) ?></h1>
  </div>
  <span class="status-pill status-neutral"><?= e(str_replace('_', ' ', (string) $meeting['status'])) ?></span>
</div>
<div class="row g-3">
  <div class="col-lg-6">
    <?php
    $sections = [
      'segue' => ['Segue', $meeting['segue_notes']],
      'headlines' => ['Headlines', $meeting['headlines']],
      'scorecard' => ['Scorecard review', $meeting['scorecard_notes']],
      'rocks' => ['Rock review', $meeting['rock_notes']],
      'ids' => ['IDS notes', $meeting['ids_notes']],
    ];
    foreach ($sections as $key => [$label, $notes]):
    ?>
      <section class="panel mb-3">
        <h2 class="section-title"><?= e($label) ?></h2>
        <?php if ($notes): ?><p><?= nl2br(e((string) $notes)) ?></p><?php endif; ?>
        <?php if ($canEdit): ?>
          <form method="post" action="<?= e(url('/meetings/' . $meeting['id'])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="<?= e($key) ?>">
            <textarea class="form-control mb-2" name="notes" rows="3"><?= e((string) $notes) ?></textarea>
            <button class="btn btn-sm btn-outline-secondary">Save</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="col-lg-6">
    <section class="panel mb-3">
      <h2 class="section-title">Scorecard exceptions</h2>
      <?php foreach ($scorecard as $row): ?>
        <div class="d-flex justify-content-between py-1">
          <a href="<?= e(url('/kpis/' . $row['kpi_id'])) ?>"><?= e($row['name']) ?></a>
          <?= status_pill((string) $row['status']) ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$scorecard): ?><p class="muted mb-0">No Watch or Off track metrics were on the scorecard when this meeting was created.</p><?php endif; ?>
    </section>
    <section class="panel mb-3">
      <h2 class="section-title">Rocks</h2>
      <?php foreach ($rocks as $rock): ?>
        <div class="d-flex justify-content-between"><span><?= e($rock['title']) ?></span><span><?= e(number_format((float) $rock['percent_complete'], 0)) ?>%</span></div>
      <?php endforeach; ?>
    </section>
    <section class="panel mb-3">
      <h2 class="section-title">To-dos</h2>
      <?php foreach ($todos as $todo): ?>
        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
          <div><?= e($todo['title']) ?><div class="muted"><?= e($todo['assignee_name'] ?? 'Unassigned') ?> · <?= e($todo['due_date'] ?? 'No date') ?></div></div>
          <?php if ($canEdit && $todo['status'] === 'open'): ?>
            <form method="post" action="<?= e(url('/todos/' . $todo['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="done"><input type="hidden" name="return_to" value="<?= e('/meetings/' . $meeting['id']) ?>"><button class="btn btn-sm btn-outline-secondary">Done</button></form>
          <?php else: ?><span class="muted"><?= e($todo['status']) ?></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/meetings/' . $meeting['id'])) ?>" class="mt-3">
          <?= csrf_field() ?>
          <input type="hidden" name="section" value="add_todo">
          <input class="form-control mb-2" name="title" placeholder="New to-do" required>
          <div class="row g-2">
            <div class="col"><select class="form-select" name="assignee_user_id"><option value="">Assignee</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col"><input class="form-control" type="date" name="due_date"></div>
          </div>
          <button class="btn btn-sm btn-ink mt-2">Add to-do</button>
        </form>
      <?php endif; ?>
    </section>
    <section class="panel mb-3">
      <h2 class="section-title">Issues · IDS</h2>
      <?php foreach ($issues as $issue): ?>
        <div class="border-bottom py-2">
          <div class="d-flex justify-content-between"><strong><?= e($issue['title']) ?></strong><span class="muted"><?= e($issue['status']) ?></span></div>
          <div class="muted"><?= e($issue['owner_name'] ?? 'Unassigned') ?> · <?= e($issue['priority']) ?></div>
          <?php if ($issue['description']): ?><div class="small mt-1"><?= nl2br(e((string) $issue['description'])) ?></div><?php endif; ?>
          <?php if ($canEdit && in_array($issue['status'], ['open', 'discussing'], true)): ?>
            <form method="post" action="<?= e(url('/issues/' . $issue['id'])) ?>" class="mt-2">
              <?= csrf_field() ?>
              <input type="hidden" name="return_to" value="<?= e('/meetings/' . $meeting['id']) ?>">
              <textarea class="form-control mb-1" name="discussed_notes" rows="2" placeholder="Discuss"><?= e($issue['discussed_notes'] ?? '') ?></textarea>
              <textarea class="form-control mb-1" name="solution" rows="2" placeholder="Solve"><?= e($issue['solution'] ?? '') ?></textarea>
              <div class="d-flex gap-2">
                <select class="form-select form-select-sm" name="status"><option value="discussing">Discussing</option><option value="solved">Solved</option><option value="open">Open</option><option value="dropped">Dropped</option></select>
                <button class="btn btn-sm btn-outline-secondary">Save IDS</button>
              </div>
            </form>
          <?php elseif ($issue['solution']): ?>
            <div class="small mt-1">Solution: <?= e($issue['solution']) ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/meetings/' . $meeting['id'])) ?>" class="mt-3">
          <?= csrf_field() ?>
          <input type="hidden" name="section" value="add_issue">
          <input class="form-control mb-2" name="title" placeholder="New issue" required>
          <textarea class="form-control mb-2" name="description" rows="2" placeholder="Identify"></textarea>
          <button class="btn btn-sm btn-ink">Add issue</button>
        </form>
      <?php endif; ?>
    </section>
    <section class="panel">
      <h2 class="section-title">Meeting rating</h2>
      <?php if ($meeting['rating'] !== null): ?><p>Rated <?= e($meeting['rating']) ?> / 10. <?= e($meeting['rating_notes'] ?? '') ?></p><?php endif; ?>
      <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('/meetings/' . $meeting['id'])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="section" value="rating">
          <div class="row g-2">
            <div class="col-4"><input class="form-control" name="rating" type="number" min="1" max="10" step="0.5" placeholder="1-10" required></div>
            <div class="col-8"><input class="form-control" name="rating_notes" placeholder="What made it that rating?"></div>
          </div>
          <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="close_meeting" id="close_meeting"><label class="form-check-label" for="close_meeting">Close the meeting</label></div>
          <button class="btn btn-ink mt-2">Save rating</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</div>
