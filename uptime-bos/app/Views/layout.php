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
<div class="app-shell">
  <aside class="sidebar">
    <a class="wordmark" href="<?= e(url('/dashboard')) ?>">
      <span class="wordmark-name">Uptime USA</span>
      <span class="wordmark-product">Business Operating System</span>
    </a>
    <?php \App\Core\View::partial('partials/nav', ['nav' => $nav, 'adminNav' => $adminNav]); ?>
  </aside>
  <div class="content">
    <header class="topbar">
      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNav">Menu</button>
        <div>
          <div class="fw-semibold"><?= e($title) ?></div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-3">
        <?php if ($unread): ?>
          <div class="dropdown">
            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">Alerts (<?= count($unread) ?>)</button>
            <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 280px">
              <?php foreach ($unread as $note): ?>
                <a class="dropdown-item small" href="<?= e(url((string) ($note['link_path'] ?: '/dashboard'))) ?>"><?= e($note['message']) ?></a>
              <?php endforeach; ?>
              <form method="post" action="<?= e(url('/notifications/read')) ?>" class="mt-2">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e(parse_url($_SERVER['REQUEST_URI'] ?? '/dashboard', PHP_URL_PATH) ?: '/dashboard') ?>">
                <button class="btn btn-sm btn-link">Mark read</button>
              </form>
            </div>
          </div>
        <?php endif; ?>
        <?php if ($currentUser): ?>
          <div class="who">
            <strong><?= e($currentUser['name']) ?></strong>
            <span><?= e($currentUser['role_name']) ?></span>
          </div>
          <form method="post" action="<?= e(url('/logout')) ?>">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-secondary">Sign out</button>
          </form>
        <?php endif; ?>
      </div>
    </header>
    <main class="page">
      <?php if (!empty($sampleMode)): ?>
        <div class="sample-banner">Illustrative sample data for Uptime USA. These figures are not live results.</div>
      <?php endif; ?>
      <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= e($flash['type'] === 'info' ? 'info' : ($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warning' ? 'warning' : 'danger'))) ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<div class="offcanvas offcanvas-start" tabindex="-1" id="mobileNav">
  <div class="offcanvas-header" style="background:#1a2b3c;color:#fff">
    <div class="wordmark"><span class="wordmark-name">Uptime USA</span><span class="wordmark-product">Business Operating System</span></div>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body" style="background:#1a2b3c">
    <?php \App\Core\View::partial('partials/nav', ['nav' => $nav, 'adminNav' => $adminNav]); ?>
  </div>
</div>
<script src="<?= e(asset('vendor/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
