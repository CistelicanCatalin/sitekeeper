<div class="head">
  <div>
    <h1>Clients</h1>
    <div class="sub">Group sites per client, send monthly reports, publish status pages.</div>
  </div>
  <a class="btn go" href="?p=client-form">New client</a>
</div>

<section class="panel">
  <?php if (!$clients): ?>
    <div class="empty"><b>No clients yet.</b>Create one, then assign sites to it. Each client can get a monthly report and a public status page.<br><br><a class="btn go" href="?p=client-form">New client</a></div>
  <?php else: ?>
  <div class="board-wrap">
  <table class="table">
    <thead><tr><th>Client</th><th class="r">Sites</th><th class="r">Uptime 30d</th><th>Monthly report</th><th>Status page</th></tr></thead>
    <tbody>
    <?php foreach ($clients as $c): ?>
      <tr>
        <td><a class="site-name" href="?p=client&id=<?= (int) $c['id'] ?>"><b><?= e($c['name']) ?></b></a><?php if ($c['contact_name']): ?><span class="host"><?= e($c['contact_name']) ?></span><?php endif; ?></td>
        <td class="r num"><?= (int) $c['sites'] ?><?= $c['down'] ? ' <span class="t-bad">· ' . (int) $c['down'] . ' down</span>' : '' ?></td>
        <td class="r"><?= uptime_num($c['uptime30']) ?></td>
        <td><?php if (!$c['report_enabled']): ?><span class="t-nil">off</span>
            <?php else: ?><span class="t-ok">on</span> <span class="t-nil num" style="font-size:12px"><?= $c['last_report'] && $c['last_report']['sent_at'] ? '· sent ' . e(date('j M', strtotime($c['last_report']['sent_at']))) : '· first on the 1st' ?></span><?php endif; ?></td>
        <td><?= $c['status_enabled'] && $c['status_slug'] ? '<a class="num" href="status.php?s=' . e($c['status_slug']) . '" target="_blank" rel="noopener">/' . e($c['status_slug']) . ' ↗</a>' : '<span class="t-nil">off</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
<?php if ($unassigned): ?><p class="t-nil" style="margin-top:12px;font-size:13px"><?= $unassigned ?> site(s) have no client yet. Assign them from each site's Edit page.</p><?php endif; ?>
