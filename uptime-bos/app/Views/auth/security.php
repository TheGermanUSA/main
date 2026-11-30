<section class="panel mb-3">
  <h2 class="section-title">Multi-factor authentication</h2>
  <p>TOTP is optional. It is enforced on sign-in only after you confirm a code for your own account. Other users are unchanged.</p>
  <?php if ($recoveryCodes): ?>
    <div class="alert alert-warning">
      <strong>Recovery codes, shown once:</strong>
      <ul class="mb-0"><?php foreach ($recoveryCodes as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>
  <?php if ($mfa && (int) $mfa['enabled'] === 1): ?>
    <p>MFA is on for this account<?= $mfa['confirmed_at'] ? ' since ' . e($mfa['confirmed_at']) : '' ?>.</p>
    <form method="post" action="<?= e(url('/account/security')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="mfa_action" value="disable">
      <div class="mb-2"><input class="form-control" type="password" name="password" placeholder="Current password" required></div>
      <button class="btn btn-outline-danger">Turn MFA off</button>
    </form>
  <?php elseif ($mfa): ?>
    <p>Add this secret to an authenticator app, then enter a current code.</p>
    <p><code><?= e($mfa['secret']) ?></code></p>
    <?php if ($provisioning): ?><p class="small text-break"><?= e($provisioning) ?></p><?php endif; ?>
    <form method="post" action="<?= e(url('/account/security')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="mfa_action" value="confirm">
      <div class="row g-2"><div class="col-md-4"><input class="form-control" name="code" placeholder="6-digit code" required></div><div class="col-md-3"><button class="btn btn-ink">Confirm and enable</button></div></div>
    </form>
  <?php else: ?>
    <form method="post" action="<?= e(url('/account/security')) ?>"><?= csrf_field() ?><input type="hidden" name="mfa_action" value="start"><button class="btn btn-ink">Start enrollment</button></form>
  <?php endif; ?>
</section>
<section class="panel">
  <h2 class="section-title">Password</h2>
  <form method="post" action="<?= e(url('/account/security')) ?>" class="row g-2">
    <?= csrf_field() ?>
    <input type="hidden" name="mfa_action" value="password">
    <div class="col-md-4"><input class="form-control" type="password" name="current_password" placeholder="Current password" required></div>
    <div class="col-md-4"><input class="form-control" type="password" name="new_password" placeholder="New password (12+)" required></div>
    <div class="col-md-2"><button class="btn btn-outline-secondary">Update</button></div>
  </form>
</section>
