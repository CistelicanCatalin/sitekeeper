<?php
declare(strict_types=1);

// Public status page for one client: status.php?s=<slug>. No login, no internal notes.

require __DIR__ . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$slug = (string) ($_GET['s'] ?? '');
$client = $slug !== '' && db_installed() ? q_one('SELECT * FROM clients WHERE status_slug = ? AND status_enabled = 1', [$slug]) : null;
if (!$client) {
    http_response_code(404);
    $title = 'Status page not found';
    $content = '<div class="panel"><div class="empty"><b>No status page here.</b>Check the address you were given.</div></div>';
    $noindex = true;
    require SK_ROOT . '/app/views/public.php';
    exit;
}

$sites = q_all('SELECT * FROM sites WHERE client_id = ? AND active = 1 ORDER BY name', [$client['id']]);
$siteIds = array_map('intval', array_column($sites, 'id')) ?: [0];
$in = implode(',', $siteIds);

$maintenance = q_all(
    "SELECT * FROM maintenance WHERE is_public = 1 AND ends_at > NOW() AND starts_at < NOW() + INTERVAL 14 DAY
       AND (client_id = ? OR site_id IN ({$in}) OR (client_id IS NULL AND site_id IS NULL)) ORDER BY starts_at", [$client['id']]);
$liveMaint = array_filter($maintenance, fn ($m) => strtotime($m['starts_at']) <= time());
$open = q_all("SELECT i.*, s.name AS site_name FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.site_id IN ({$in}) AND i.is_public = 1 AND i.resolved_at IS NULL ORDER BY i.started_at DESC");
$past = q_all("SELECT i.*, s.name AS site_name FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.site_id IN ({$in}) AND i.is_public = 1 AND i.resolved_at IS NOT NULL AND i.started_at > NOW() - INTERVAL 14 DAY ORDER BY i.started_at DESC");
$updates = fn (int $id) => q_all('SELECT * FROM incident_updates WHERE incident_id = ? AND is_public = 1 ORDER BY created_at', [$id]);

$down = array_filter($sites, fn ($s) => $s['status'] === 'down');
[$bannerClass, $bannerLed, $bannerText] = match (true) {
    (bool) $down && count($down) === count($sites) => ['b-bad', 'down', 'Major outage'],
    (bool) $down => ['b-bad', 'down', count($down) . ' of ' . count($sites) . ' services are having problems'],
    (bool) $liveMaint => ['b-warn', 'wait', 'Scheduled maintenance in progress'],
    default => ['', 'up', 'All services are operating normally'],
};

ob_start();
?>
<header class="page-head">
  <div>
    <h1><?= e($client['status_title'] ?: $client['name'] . ' · status') ?></h1>
    <div class="sub">updated <?= e(date('j M Y, H:i')) ?> (<?= e(date_default_timezone_get()) ?>)</div>
  </div>
</header>

<div class="banner <?= $bannerClass ?>"><span class="led <?= $bannerLed ?>"><i></i></span><?= e($bannerText) ?></div>

<?php if ($open): ?>
<section class="panel alert" style="margin-bottom:20px">
  <header><h2>Ongoing incidents</h2></header>
  <?php foreach ($open as $inc): ?>
    <div class="notice">
      <h3><?= e($inc['title'] ?: 'Service unavailable') ?> · <?= e($inc['site_name']) ?></h3>
      <div class="meta">since <?= e(date('j M H:i', strtotime($inc['started_at']))) ?> · <?= e(incident_duration($inc)) ?></div>
      <ol><?php foreach ($updates((int) $inc['id']) as $u): ?><li><b><?= e($u['kind']) ?></b><?= e(date('H:i', strtotime($u['created_at']))) ?> · <?= e($u['kind'] === 'detected' ? 'We detected a problem and are looking into it.' : $u['message']) ?></li><?php endforeach; ?></ol>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($maintenance): ?>
<section class="panel maint" style="margin-bottom:20px">
  <header><h2>Maintenance</h2></header>
  <?php foreach ($maintenance as $m): ?>
    <div class="notice">
      <h3><?= e($m['title']) ?><?= strtotime($m['starts_at']) <= time() ? ' <span class="tag-live">in progress</span>' : '' ?></h3>
      <div class="meta"><?= e(date('j M H:i', strtotime($m['starts_at']))) ?> → <?= e(date('j M H:i', strtotime($m['ends_at']))) ?></div>
      <?php if ($m['notes']): ?><div style="color:var(--text-2)"><?= e($m['notes']) ?></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="panel" style="margin-bottom:20px">
  <header><h2>Services</h2><span class="meta">uptime over the last 90 days</span></header>
  <?php if (!$sites): ?><div class="empty">No services listed yet.</div><?php endif; ?>
  <?php foreach ($sites as $s): $u = uptime((int) $s['id'], 90); ?>
    <div class="svc">
      <div class="svc-top">
        <b><?= e($s['name']) ?></b>
        <span><?= led($s) ?> &nbsp; <?= uptime_num($u) ?></span>
      </div>
      <?= day_bars(uptime_days((int) $s['id'], 90)) ?>
      <div class="bars-legend"><span>90 days ago</span><span>today</span></div>
    </div>
  <?php endforeach; ?>
</section>

<section class="panel">
  <header><h2>Past incidents</h2><span class="meta">last 14 days</span></header>
  <?php if (!$past): ?>
    <div class="empty">No incidents in the last 14 days.</div>
  <?php else: foreach ($past as $inc): ?>
    <div class="notice">
      <h3><?= e($inc['title'] ?: 'Service unavailable') ?> · <?= e($inc['site_name']) ?></h3>
      <div class="meta"><?= e(date('j M H:i', strtotime($inc['started_at']))) ?> · resolved after <?= e(incident_duration($inc)) ?></div>
      <ol><?php foreach ($updates((int) $inc['id']) as $u): ?><li><b><?= e($u['kind']) ?></b><?= e(date('H:i', strtotime($u['created_at']))) ?> · <?= e($u['kind'] === 'detected' ? 'We detected a problem and started investigating.' : $u['message']) ?></li><?php endforeach; ?></ol>
    </div>
  <?php endforeach; endif; ?>
</section>
<?php
$content = ob_get_clean();
$title = ($client['status_title'] ?: $client['name'] . ' status');
$refresh = 60;
require SK_ROOT . '/app/views/public.php';
