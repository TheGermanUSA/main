<p class="muted">Vision, People, Data, Issues, Process, and Traction.</p>
<div class="row g-3">
  <div class="col-lg-6">
    <section class="panel mb-3" id="vision">
      <h2 class="section-title">Vision and goals</h2>
      <?php foreach ($goals as $goal): ?>
        <div class="mb-2">
          <div class="muted"><?= e(str_replace('_', ' ', (string) $goal['horizon'])) ?><?= $goal['fiscal_year'] ? ' · ' . e((string) $goal['fiscal_year']) : '' ?></div>
          <strong><?= e($goal['title']) ?></strong>
          <?php if ($goal['target_value']): ?><span class="muted"> · <?= e($goal['target_value']) ?></span><?php endif; ?>
          <?php if ($goal['description']): ?><div><?= e($goal['description']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
    <section class="panel mb-3">
      <h2 class="section-title">Values</h2>
      <?php foreach ($values as $value): ?>
        <div class="mb-2"><strong><?= e($value['title']) ?></strong><div class="muted"><?= e($value['description'] ?? '') ?></div></div>
      <?php endforeach; ?>
    </section>
    <section class="panel">
      <h2 class="section-title">Process</h2>
      <?php foreach ($sops as $sop): ?>
        <details class="mb-2">
          <summary><strong><?= e($sop['code']) ?></strong> <?= e($sop['title']) ?> <span class="muted">v<?= e($sop['version']) ?></span></summary>
          <div class="mt-2"><?= nl2br(e($sop['body'])) ?></div>
        </details>
      <?php endforeach; ?>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel mb-3" id="people">
      <h2 class="section-title">People · accountability chart</h2>
      <?php foreach ($seats as $seat): ?>
        <div class="mb-2">
          <strong><?= e($seat['seat_title']) ?></strong>
          <div class="muted"><?= e($seat['person_name'] ?? 'Open seat') ?><?= $seat['reports_to_title'] ? ' · reports to ' . e($seat['reports_to_title']) : '' ?></div>
          <?php if ($seat['roles_responsibilities']): ?><div class="small"><?= e($seat['roles_responsibilities']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
    <?php if ($scorecard): ?>
      <section class="panel mb-3" id="data">
        <h2 class="section-title">Data</h2>
        <p class="muted">Company scorecard. Issues live in Issues & To-Dos. Traction lives in Quarterly Rocks and Level 10.</p>
        <?php \App\Core\View::partial('partials/kpi_rows', ['kpis' => $scorecard]); ?>
      </section>
    <?php endif; ?>
    <?php if ($canEdit): ?>
      <section class="panel">
        <h2 class="section-title">Add to the plan</h2>
        <form method="post" action="<?= e(url('/strategy')) ?>" class="mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="goal">
          <div class="row g-2">
            <div class="col-8"><input class="form-control" name="title" placeholder="Goal" required></div>
            <div class="col-4"><select class="form-select" name="horizon"><option value="annual">Annual</option><option value="vision">Vision</option><option value="long_term">Long term</option><option value="budget">Budget</option><option value="quarter">Quarter</option></select></div>
            <div class="col-6"><input class="form-control" name="target_value" placeholder="Target"></div>
            <div class="col-3"><input class="form-control" name="fiscal_year" placeholder="Year"></div>
            <div class="col-3"><button class="btn btn-ink w-100">Add</button></div>
          </div>
        </form>
        <form method="post" action="<?= e(url('/strategy')) ?>" class="mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="value">
          <div class="row g-2"><div class="col-9"><input class="form-control" name="title" placeholder="Value" required></div><div class="col-3"><button class="btn btn-outline-secondary w-100">Add</button></div></div>
        </form>
        <form method="post" action="<?= e(url('/strategy')) ?>" class="mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="seat">
          <div class="row g-2">
            <div class="col-8"><input class="form-control" name="seat_title" placeholder="Seat" required></div>
            <div class="col-4"><button class="btn btn-outline-secondary w-100">Add</button></div>
            <div class="col-12"><select class="form-select" name="user_id"><option value="">Person</option><?php foreach ($owners as $owner): ?><option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-12"><select class="form-select" name="reports_to_id"><option value="">Reports to seat</option><?php foreach ($seats as $seat): ?><option value="<?= e((string) $seat['id']) ?>"><?= e($seat['seat_title']) ?></option><?php endforeach; ?></select></div>
          </div>
        </form>
        <form method="post" action="<?= e(url('/strategy')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="sop">
          <div class="row g-2">
            <div class="col-4"><input class="form-control" name="code" placeholder="SOP-OPS-003" required></div>
            <div class="col-8"><input class="form-control" name="title" placeholder="Title" required></div>
            <div class="col-12"><textarea class="form-control" name="body" rows="4" placeholder="Steps" required></textarea></div>
            <div class="col-12"><button class="btn btn-outline-secondary">Add process</button></div>
          </div>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>
