<section class="panel">
  <div class="table-responsive">
    <table class="table table-sm">
      <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Entity</th><th>Summary</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td><?= e($row['created_at']) ?></td>
          <td><?= e($row['user_name'] ?? 'System') ?></td>
          <td><?= e($row['action']) ?></td>
          <td><?= e($row['entity_type']) ?> <?= e($row['entity_id'] ?? '') ?></td>
          <td><?= e($row['summary'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
