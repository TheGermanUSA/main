<div class="nav-section">Operate</div>
<?php foreach ($nav as $item): ?>
  <a class="side-link <?= e(nav_active($item['href'])) ?>" href="<?= e(url($item['href'])) ?>"><?= e($item['label']) ?></a>
<?php endforeach; ?>
<?php if ($adminNav): ?>
  <div class="nav-section">Configuration</div>
  <?php foreach ($adminNav as $item): ?>
    <a class="side-link <?= e(nav_active($item['href'])) ?>" href="<?= e(url($item['href'])) ?>"><?= e($item['label']) ?></a>
  <?php endforeach; ?>
<?php endif; ?>
<a class="side-link <?= e(nav_active('/account/security')) ?>" href="<?= e(url('/account/security')) ?>">Security</a>
