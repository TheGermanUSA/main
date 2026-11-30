<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> · Uptime USA Business Operating System</title>
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
  <div class="auth-wrap">
    <div class="auth-card">
      <div class="wordmark mb-3" style="color:var(--ink)">
        <span class="wordmark-name">Uptime USA</span>
        <span class="wordmark-product" style="color:#5d7182">Business Operating System</span>
      </div>
      <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warning' ? 'warning' : 'danger')) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>
      <?= $content ?>
    </div>
  </div>
</body>
</html>
