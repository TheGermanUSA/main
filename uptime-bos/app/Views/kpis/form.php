<form method="post" action="<?= e(url('/kpis')) ?>" class="panel">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Code</label><input class="form-control" name="code" required placeholder="NEW_LOGO_RETENTION"></div>
    <div class="col-md-8"><label class="form-label">Name</label><input class="form-control" name="name" required></div>
    <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2"></textarea></div>
    <div class="col-md-4">
      <label class="form-label">Department</label>
      <select class="form-select" name="department_id">
        <option value="">Company</option>
        <?php foreach ($departments as $department): ?>
          <option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label">Category</label>
      <select class="form-select" name="category">
        <?php foreach (['finance', 'sales', 'customer', 'service', 'people', 'company'] as $category): ?>
          <option value="<?= e($category) ?>"><?= e(ucfirst($category)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label">Owner</label>
      <select class="form-select" name="owner_user_id">
        <option value="">Unassigned</option>
        <?php foreach ($owners as $owner): ?>
          <option value="<?= e((string) $owner['id']) ?>"><?= e($owner['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Frequency</label>
      <select class="form-select" name="frequency"><option>weekly</option><option selected>monthly</option><option>quarterly</option></select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Unit</label>
      <select class="form-select" name="unit"><option>dollars</option><option>percent</option><option>count</option><option>days</option><option>minutes</option></select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Direction</label>
      <select class="form-select" name="polarity"><option value="higher_better">Higher is better</option><option value="lower_better">Lower is better</option></select>
    </div>
    <div class="col-md-3"><label class="form-label">Default target</label><input class="form-control" name="default_target" required></div>
    <div class="col-md-4"><label class="form-label">Good ratio</label><input class="form-control" name="green_ratio" value="0.95" required><div class="muted">1.00 means 100% of target.</div></div>
    <div class="col-md-4"><label class="form-label">Watch ratio</label><input class="form-control" name="yellow_ratio" value="0.80" required></div>
    <div class="col-md-4"><label class="form-label">Sort</label><input class="form-control" name="sort_order" value="100"></div>
    <div class="col-12 form-check ms-2">
      <input class="form-check-input" type="checkbox" name="show_on_company_scorecard" id="scorecard">
      <label class="form-check-label" for="scorecard">Show on the company scorecard (CEO or administrator)</label>
    </div>
  </div>
  <button class="btn btn-ink mt-3">Save KPI</button>
</form>
