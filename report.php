<?php
declare(strict_types=1);

// Monthly client report.
//   report.php?t=<token>          public link sent to the client
//   report.php?c=<id>&m=YYYY-MM   preview for the logged-in admin (any month, also the current one)

require __DIR__ . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$clientId = null;
$period = null;
$admin = false;
if (!empty($_GET['t']) && db_installed()) {
    $r = q_one('SELECT * FROM reports WHERE token = ?', [(string) $_GET['t']]);
    if ($r) {
        $clientId = (int) $r['client_id'];
        $period = $r['period'];
    }
} elseif (isset($_GET['c'], $_GET['m'])) {
    start_session();
    require_login();
    $admin = true;
    $clientId = (int) $_GET['c'];
    $period = preg_match('~^\d{4}-\d{2}$~', (string) $_GET['m']) ? (string) $_GET['m'] : date('Y-m');
}
if (!$clientId || !q_one('SELECT id FROM clients WHERE id = ?', [$clientId])) {
    http_response_code(404);
    $title = 'Report not found';
    $content = '<div class="panel"><div class="empty"><b>This report link is not valid.</b>Ask for a new link.</div></div>';
    $noindex = true;
    require SK_ROOT . '/app/views/public.php';
    exit;
}

$d = report_data($clientId, $period);
$client = $d['client'];
$monthLabel = date('F Y', strtotime($period . '-01'));
$inProgress = $period === date('Y-m');
$daysInMonth = (int) date('t', strtotime($period . '-01'));

$summary = match (true) {
    $d['checks'] === 0 => 'There is no monitoring data for this month yet.',
    $d['incident_count'] === 0 => 'Every website stayed online the whole month. No incidents.',
    default => $d['incident_count'] . ' incident' . ($d['incident_count'] > 1 ? 's' : '') . ' with ' . fmt_minutes($d['down_minutes']) . ' of downtime in total. Details below.',
};

ob_start();
?>
<div class="report">
<header class="page-head">
  <div>
    <h1><?= e($client['name']) ?></h1>
    <div class="sub">website report · <?= e($monthLabel) ?><?= $inProgress ? ' · month in progress' : '' ?></div>
  </div>
  <button class="btn small print-btn" onclick="window.print()">Save as PDF</button>
</header>

<p class="lede"><?= e($summary) ?></p>

<div class="kpis">
  <div class="kpi"><b class="t-<?= uptime_tone($d['uptime']) ?>"><?= e(fmt_pct($d['uptime'])) ?></b><span>uptime</span></div>
  <div class="kpi"><b><?= (int) $d['incident_count'] ?></b><span>incidents</span></div>
  <div class="kpi"><b><?= $d['down_minutes'] ? e(fmt_minutes($d['down_minutes'])) : '0' ?></b><span>downtime</span></div>
  <div class="kpi"><b><?= $d['avg_ms'] !== null ? (int) $d['avg_ms'] . '<small class="t-nil">ms</small>' : '—' ?></b><span>avg response</span></div>
  <div class="kpi"><b><?= number_format($d['checks']) ?></b><span>checks run</span></div>
</div>

<section>
  <h2>Websites</h2>
  <div class="panel">
  <?php foreach ($d['sites'] as $s):
      $bars = [];
      for ($i = 1; $i <= $daysInMonth; $i++) {
          $day = sprintf('%s-%02d', $period, $i);
          $bars[] = ['day' => $day, 'pct' => $s['days'][$day] ?? null];
      } ?>
    <div class="svc">
      <div class="svc-top">
        <span><b><?= e($s['name']) ?></b> <span class="t-nil num" style="font-size:12px">· <?= e(host_of($s['url'])) ?></span></span>
        <span><?= uptime_num($s['uptime']) ?></span>
      </div>
      <?= day_bars($bars) ?>
      <div class="bars-legend">
        <span>1 <?= e(date('M', strtotime($period . '-01'))) ?></span>
        <span>
          avg <?= $s['avg_ms'] !== null ? (int) $s['avg_ms'] . ' ms' : '—' ?>
          · <?= count($s['incidents']) ?> incident(s)<?= $s['down_minutes'] ? ', ' . e(fmt_minutes($s['down_minutes'])) . ' down' : '' ?>
          · SSL <?= ($x = days_until($s['ssl_expires_at'])) !== null ? ($x < 0 ? 'expired' : $x . ' days left') : '—' ?>
          · domain <?= ($x = days_until($s['domain_expires_at'])) !== null ? ($x < 0 ? 'expired' : $x . ' days left') : '—' ?>
          <?= $s['wp_version'] && $s['wp_version'] !== 'hidden' ? '· WordPress ' . e($s['wp_version']) . ($d['wp_latest'] && version_compare($s['wp_version'], $d['wp_latest'], '<') ? ' (update available)' : ' (up to date)') : '' ?>
        </span>
        <span><?= $daysInMonth ?></span>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$d['sites']): ?><div class="empty">No websites are linked to this client yet.</div><?php endif; ?>
  </div>
</section>

<?php $incidents = array_merge(...array_map(fn ($s) => array_map(fn ($i) => $i + ['site_name' => $s['name']], $s['incidents']), $d['sites'] ?: [['incidents' => [], 'name' => '']])); ?>
<?php if ($incidents): ?>
<section>
  <h2>Incidents</h2>
  <div class="panel">
    <table class="table">
      <thead><tr><th>When</th><th>Website</th><th>What happened</th><th class="r">Duration</th></tr></thead>
      <tbody>
      <?php foreach ($incidents as $inc): ?>
        <tr>
          <td class="num"><?= e(date('j M H:i', strtotime($inc['started_at']))) ?></td>
          <td><b><?= e($inc['site_name']) ?></b></td>
          <td style="color:var(--text-2)"><?= e($inc['root_cause'] ?: $inc['cause']) ?></td>
          <td class="r num"><?= e(incident_duration($inc)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($d['work']): ?>
<section>
  <h2>Work done this month</h2>
  <div class="panel">
    <table class="table">
      <tbody>
      <?php foreach ($d['work'] as $w): ?>
        <tr><td class="num" style="width:90px"><?= e(date('j M', strtotime($w['done_on']))) ?></td><td><?= e($w['description']) ?><?= $w['site_name'] ? ' <span class="t-nil">· ' . e($w['site_name']) . '</span>' : '' ?></td><td class="r num"><?= $w['minutes'] ? e(fmt_minutes((int) $w['minutes'])) : '' ?></td></tr>
      <?php endforeach; ?>
      <?php if ($d['work_minutes']): ?><tr><td></td><td><b>Total</b></td><td class="r num"><b><?= e(fmt_minutes($d['work_minutes'])) ?></b></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($d['maintenance']): ?>
<section>
  <h2>Planned maintenance</h2>
  <div class="panel">
    <table class="table"><tbody>
      <?php foreach ($d['maintenance'] as $m): ?>
        <tr><td class="num" style="width:180px"><?= e(date('j M H:i', strtotime($m['starts_at']))) ?> → <?= e(date('H:i', strtotime($m['ends_at']))) ?></td><td><?= e($m['title']) ?><?= $m['site_name'] ? ' <span class="t-nil">· ' . e($m['site_name']) . '</span>' : '' ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
  </div>
</section>
<?php endif; ?>

<p class="t-nil" style="font-size:12px">Uptime is measured from outside every few minutes. Time spent in announced maintenance does not count as downtime.</p>
</div>
<?php
$content = ob_get_clean();
$title = $client['name'] . ' · website report · ' . $monthLabel;
$noindex = true;
$bodyClass = 'paper';
require SK_ROOT . '/app/views/public.php';
