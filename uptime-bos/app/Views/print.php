<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · Uptime USA Business Operating System</title>
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<main class="page">
  <div class="d-flex justify-content-between align-items-end mb-3">
    <div>
      <div class="wordmark" style="color:var(--ink)">
        <span class="wordmark-name">Uptime USA</span>
        <span class="wordmark-product" style="color:#5d7182">Business Operating System</span>
      </div>
      <h1 class="h3 mt-2"><?= e($title) ?></h1>
    </div>
    <button class="btn btn-ink no-print" onclick="window.print()">Print / Save PDF</button>
  </div>
  <?php if (!empty($sampleMode)): ?>
    <div class="sample-banner">Illustrative sample data.</div>
  <?php endif; ?>
  <?= $content ?>
</main>
</body>
</html>
