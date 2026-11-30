<h1 class="h4 mb-3">Verification code</h1>
<p class="muted">Enter the 6-digit code from your authenticator app, or a recovery code.</p>
<form method="post" action="<?= e(url('/mfa')) ?>">
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label" for="code">Code</label>
    <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
  </div>
  <button class="btn btn-ink w-100">Verify</button>
</form>
