<div class="panel">
  <div class="muted"><?= e((string) $code) ?></div>
  <h1 class="h3"><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <?php if (!empty($currentUser)): ?>
    <a class="btn btn-ink" href="<?= e(url('/dashboard')) ?>">Back to the operating system</a>
  <?php else: ?>
    <a class="btn btn-ink" href="<?= e(url('/login')) ?>">Sign in</a>
  <?php endif; ?>
</div>
