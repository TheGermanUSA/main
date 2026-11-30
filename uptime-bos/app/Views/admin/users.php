<section class="panel mb-3">
  <h2 class="section-title">People with access</h2>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Active</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $user): ?>
        <tr>
          <td><?= e($user['name']) ?><div class="muted"><?= e($user['title'] ?? '') ?></div></td>
          <td><?= e($user['email']) ?></td>
          <td colspan="3">
            <form method="post" action="<?= e(url('/admin/users/' . $user['id'])) ?>" class="row g-2 align-items-center">
              <?= csrf_field() ?>
              <div class="col-md-3"><select class="form-select form-select-sm" name="role_id"><?php foreach ($roles as $role): ?><option value="<?= e((string) $role['id']) ?>" <?= (int) $user['role_id'] === (int) $role['id'] ? 'selected' : '' ?>><?= e($role['name']) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-3"><select class="form-select form-select-sm" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>" <?= (int) $user['department_id'] === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-2"><input class="form-control form-control-sm" name="password" placeholder="New password"></div>
              <div class="col-md-2 form-check ms-2"><input class="form-check-input" type="checkbox" name="active" <?= (int) $user['active'] === 1 ? 'checked' : '' ?>><label class="form-check-label">Active</label></div>
              <div class="col-md-1"><button class="btn btn-sm btn-outline-secondary">Save</button></div>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<section class="panel">
  <h2 class="section-title">Create user</h2>
  <form method="post" action="<?= e(url('/admin/users')) ?>" class="row g-2">
    <?= csrf_field() ?>
    <div class="col-md-3"><input class="form-control" name="name" placeholder="Name" required></div>
    <div class="col-md-3"><input class="form-control" type="email" name="email" placeholder="Email" required></div>
    <div class="col-md-2"><input class="form-control" name="title" placeholder="Title"></div>
    <div class="col-md-2"><select class="form-select" name="role_id"><?php foreach ($roles as $role): ?><option value="<?= e((string) $role['id']) ?>"><?= e($role['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select class="form-select" name="department_id"><option value="">Department</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><input class="form-control" name="password" placeholder="Initial password (12+)" required></div>
    <div class="col-md-2"><button class="btn btn-ink">Create</button></div>
  </form>
</section>
