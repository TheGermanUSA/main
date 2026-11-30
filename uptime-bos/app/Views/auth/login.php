<h1 class="h4 mb-3">Sign in</h1>
<form method="post" action="<?= e(url('/login')) ?>">
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label" for="email">Email</label>
    <input class="form-control" id="email" name="email" type="email" autocomplete="username" required>
  </div>
  <div class="mb-3">
    <label class="form-label" for="password">Password</label>
    <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
  </div>
  <button class="btn btn-ink w-100">Sign in</button>
</form>
<p class="muted mt-3 mb-0">Demo accounts are listed in the README. Multi-factor authentication is optional and is required only after you enroll.</p>
