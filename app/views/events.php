<div class="head"><div><h1>Event log</h1><div class="sub">Everything SiteKeeper noticed or sent, newest first.</div></div></div>
<section class="panel">
  <?php if (!$events): ?>
    <div class="empty">Quiet so far. Outages, recoveries, expiry warnings, maintenance and reports appear here.</div>
  <?php else: ?>
  <ul class="rows">
    <?php foreach ($events as $ev): ?>
      <li>
        <span class="k <?= e($ev['type']) ?>"><?= e($ev['type']) ?></span>
        <span class="main"><?php if ($ev['site_id']): ?><a href="?p=site&id=<?= (int) $ev['site_id'] ?>"><?= e($ev['site_name']) ?></a> · <?php endif; ?><?= e($ev['message']) ?></span>
        <span class="when"><?= when($ev['created_at'], 'j M H:i') ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
