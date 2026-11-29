<?php
$scope = fn ($m) => $m['site_name'] ?? ($m['client_name'] ? 'All sites of ' . $m['client_name'] : 'All sites');
?>
<div class="head">
  <div>
    <h1>Maintenance</h1>
    <div class="sub">During a window, checks keep running but failures neither alert nor open incidents, and they do not count against uptime.</div>
  </div>
  <a class="btn go" href="?p=maintenance-form">Schedule maintenance</a>
</div>

<section class="panel" style="margin-bottom:20px">
  <header><h2>Live and upcoming</h2></header>
  <?php if (!$upcoming): ?>
    <div class="empty">Nothing planned. Schedule a window before updates or a migration so alerts stay quiet.</div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th></th><th>What</th><th>Affects</th><th>From</th><th>Until</th><th>Public</th></tr></thead>
    <tbody>
    <?php foreach ($upcoming as $m): $live = strtotime($m['starts_at']) <= time(); ?>
      <tr>
        <td><?= $live ? '<span class="tag-live">live</span>' : '' ?></td>
        <td><a href="?p=maintenance-form&id=<?= (int) $m['id'] ?>"><b><?= e($m['title']) ?></b></a><?= $m['notes'] ? '<span class="host">' . e($m['notes']) . '</span>' : '' ?></td>
        <td><?= e($scope($m)) ?></td>
        <td class="num"><?= when($m['starts_at']) ?></td>
        <td class="num"><?= when($m['ends_at']) ?></td>
        <td><?= $m['is_public'] ? 'yes' : '<span class="t-nil">no</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="panel">
  <header><h2>Past</h2></header>
  <?php if (!$past): ?><div class="empty">None yet.</div><?php else: ?>
  <table class="table">
    <tbody>
    <?php foreach ($past as $m): ?>
      <tr><td><b><?= e($m['title']) ?></b></td><td><?= e($scope($m)) ?></td><td class="num t-nil"><?= when($m['starts_at']) ?> → <?= when($m['ends_at'], 'H:i') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
