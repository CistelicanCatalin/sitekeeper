<?php
$https = str_starts_with(strtolower($site['url']), 'https://');
$okChecks = array_filter($checks, fn ($c) => $c['ok']);
$avg = $okChecks ? (int) round(array_sum(array_column($okChecks, 'response_ms')) / count($okChecks)) : null;
$min = $okChecks ? min(array_map(fn ($c) => (int) $c['response_ms'], $okChecks)) : null;
$max = $okChecks ? max(array_map(fn ($c) => (int) $c['response_ms'], $okChecks)) : null;
$fails24 = count($checks) - count($okChecks);
$last24 = $checks ? 100 * count($okChecks) / count($checks) : null;
$incidents30 = array_filter($incidents, fn ($i) => strtotime($i['started_at']) > strtotime('-30 days'));
[$stateCls, $stateLabel] = site_state($site);
$hourBars = [];
for ($h = 23; $h >= 0; $h--) {
    $from = strtotime("-{$h} hours -1 hour");
    $to = strtotime("-{$h} hours");
    $in = array_filter($checks, fn ($c) => ($t = strtotime($c['checked_at'])) > $from && $t <= $to);
    $hourBars[] = ['day' => date('Y-m-d H:00', $to), 'pct' => $in ? 100 * count(array_filter($in, fn ($c) => $c['ok'])) / count($in) : null];
}
?>
<a class="back" href="<?= $site['client_id'] ? '?p=client&id=' . (int) $site['client_id'] : '?p=overview' ?>">← <?= e($site['client_name'] ?? 'Monitors') ?></a>
<div class="head">
  <div class="title-row">
    <?= orb($site) ?>
    <div>
      <h1><?= e($site['name']) ?></h1>
      <div class="sub" style="margin-top:2px">HTTP monitor for <a href="<?= e($site['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($site['url']) ?></a></div>
    </div>
  </div>
  <div class="actions">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn">Check now</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pause"><button class="btn"><?= $site['active'] ? 'Pause' : 'Resume' ?></button></form>
    <a class="btn" href="?p=site-form&id=<?= (int) $site['id'] ?>">Edit</a>
  </div>
</div>

<?php if ($maint): ?>
  <div class="flash f-warn">In maintenance until <?= e(date('j M H:i', strtotime($maint['ends_at']))) ?>: <?= e($maint['title']) ?>. Failures do not send alerts.</div>
<?php endif; ?>

<div class="cols">
  <div class="stack">
    <div class="tiles">
      <div class="tile">
        <div class="label">Current status</div>
        <div class="value t-<?= $stateCls === 'up' ? 'ok' : ($stateCls === 'down' ? 'bad' : 'nil') ?>"><?= e($stateLabel) ?></div>
        <div class="hint"><?= in_array($stateCls, ['up', 'down'], true) ? 'for ' . e(duration($site['status_since'])) : ($stateCls === 'off' ? 'monitoring is paused' : 'waiting for the first check') ?></div>
      </div>
      <div class="tile">
        <div class="label">Last check</div>
        <div class="value"><?= e(ago($site['last_checked_at'])) ?></div>
        <div class="hint">checked every <?= (int) $site['check_interval'] ?> min<?= $site['last_http_code'] ? ' · HTTP ' . (int) $site['last_http_code'] : '' ?></div>
      </div>
      <div class="tile">
        <div class="label" style="display:flex;justify-content:space-between">Last 24 hours <span class="t-<?= uptime_tone($last24) ?>"><?= e(fmt_pct($last24)) ?></span></div>
        <?= day_bars($hourBars, 'slim') ?>
        <div class="hint"><?= $fails24 ? $fails24 . ' failed check' . ($fails24 > 1 ? 's' : '') : 'No failed checks' ?></div>
      </div>
    </div>

    <?php if ($site['status'] === 'down' && $site['last_error']): ?>
      <div class="flash f-bad" role="alert" style="margin:0">Down for <?= e(duration($site['status_since'])) ?>: <?= e($site['last_error']) ?></div>
    <?php endif; ?>

    <section class="panel">
      <header><h2>Uptime</h2></header>
      <div class="split">
        <?php foreach (['7 days' => '7 days', '30 days' => '30 days', '90 days' => '90 days', 'today' => 'Today'] as $key => $label): ?>
          <div>
            <div class="label"><?= e($label) ?></div>
            <div class="value t-<?= uptime_tone($uptimes[$key] ?? null) ?>"><?= e(fmt_pct($uptimes[$key] ?? null)) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="body" style="border-top:1px solid var(--line)">
        <?= day_bars($days, 'tall') ?>
        <div class="bars-legend"><span>90 days ago</span><span><?= count($incidents30) ?> incident<?= count($incidents30) === 1 ? '' : 's' ?> in the last 30 days</span><span>Today</span></div>
      </div>
    </section>

    <section class="panel">
      <header><h2>Response time</h2><span class="meta">last 24 hours</span></header>
      <div class="split" style="grid-template-columns:repeat(3,1fr);border-bottom:1px solid var(--line)">
        <div><div class="label">Average</div><div class="value"><?= $avg !== null ? $avg . '<small class="t-nil" style="font-size:14px"> ms</small>' : '—' ?></div></div>
        <div><div class="label">Fastest</div><div class="value"><?= $min !== null ? $min . '<small class="t-nil" style="font-size:14px"> ms</small>' : '—' ?></div></div>
        <div><div class="label">Slowest</div><div class="value"><?= $max !== null ? $max . '<small class="t-nil" style="font-size:14px"> ms</small>' : '—' ?></div></div>
      </div>
      <div class="body">
        <?= response_chart($checks) ?>
        <div class="legend"><span><i></i>Total time</span><span><i class="ttfb"></i>Time to first byte</span><span><i class="fail"></i>Failed check</span></div>
      </div>
    </section>

    <section class="panel">
      <header><h2>Latest incidents</h2><a class="meta" href="?p=incidents">All incidents</a></header>
      <?php if (!$incidents): ?>
        <div class="empty">No incidents. This site has not been down since monitoring started.</div>
      <?php else: ?>
        <table class="table">
          <thead><tr><th>Status</th><th>Root cause</th><th>Started</th><th class="r">Duration</th></tr></thead>
          <tbody>
          <?php foreach ($incidents as $inc): ?>
            <tr>
              <td><?= $inc['resolved_at'] ? '<span class="flag ok">Resolved</span>' : '<span class="flag bad">Ongoing</span>' ?></td>
              <td><a href="?p=incident&id=<?= (int) $inc['id'] ?>"><?= e($inc['root_cause'] ?: $inc['cause']) ?></a></td>
              <td class="num t-nil"><?= e(date('j M Y, H:i', strtotime($inc['started_at']))) ?></td>
              <td class="r num"><?= e(incident_duration($inc)) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="panel">
      <header><h2>Domain & SSL</h2></header>
      <dl class="kv" style="grid-template-columns:110px 1fr">
        <dt>SSL</dt>
        <dd><?php if (!$https): ?><span class="t-bad">Not using HTTPS</span>
          <?php elseif ($site['ssl_expires_at']): $d = days_until($site['ssl_expires_at']); ?>
            <span class="t-<?= $d <= 7 ? 'bad' : ($d <= $sslWarn ? 'warn' : 'ok') ?>"><?= $d < 0 ? 'Expired' : 'Valid, ' . $d . ' days left' ?></span>
            <span class="note">until <?= e(date('j M Y', strtotime($site['ssl_expires_at']))) ?><?= $site['ssl_issuer'] ? ' · ' . e($site['ssl_issuer']) : '' ?></span>
            <?php if ($site['ssl_error']): ?><span class="note t-bad"><?= e($site['ssl_error']) ?></span><?php endif; ?>
          <?php else: ?><span class="t-nil">Not checked yet</span><?php endif; ?></dd>
        <dt>Domain</dt>
        <dd><?php if ($site['domain_expires_at']): $d = days_until($site['domain_expires_at']); ?>
            <span class="t-<?= $d <= 7 ? 'bad' : ($d <= $domWarn ? 'warn' : 'ok') ?>"><?= $d < 0 ? 'Expired' : $d . ' days left' ?></span>
            <span class="note"><?= e(registrable_domain(host_of($site['url']))) ?> · until <?= e(date('j M Y', strtotime($site['domain_expires_at']))) ?><?= $site['domain_manual'] ? ' · entered by hand' : '' ?></span>
          <?php else: ?><span class="t-nil">Unknown</span><span class="note"><?= e($site['domain_error'] ?? 'Not checked yet.') ?> <a href="?p=site-form&id=<?= (int) $site['id'] ?>#domain" style="text-decoration:underline">Add the date</a></span><?php endif; ?></dd>
        <dt>WordPress</dt>
        <dd><?php if ($site['wp_version'] === null): ?><span class="t-nil">Not detected</span>
          <?php elseif ($site['wp_version'] === 'hidden'): ?>Version hidden
          <?php else: $old = $wpLatest && version_compare($site['wp_version'], $wpLatest, '<'); ?>
            <span class="t-<?= $old ? 'warn' : 'ok' ?>"><?= e($site['wp_version']) ?></span>
            <span class="note"><?= $old ? e($wpLatest) . ' is available' : 'Latest version' ?></span>
          <?php endif; ?></dd>
      </dl>
    </section>

    <section class="panel">
      <header><h2>Maintenance</h2><a class="meta" href="?p=maintenance-form&site=<?= (int) $site['id'] ?>">+ Schedule</a></header>
      <div class="body" style="color:var(--text-2);font-size:14px"><?= $maint ? 'Now: ' . e($maint['title']) . ', until ' . e(date('j M H:i', strtotime($maint['ends_at']))) . '.' : 'Nothing planned. Schedule a window before updates so alerts stay quiet.' ?></div>
    </section>

    <section class="panel">
      <header><h2>Settings</h2></header>
      <dl class="kv" style="grid-template-columns:110px 1fr">
        <dt>Client</dt><dd><?= $site['client_id'] ? '<a href="?p=client&id=' . (int) $site['client_id'] . '">' . e($site['client_name']) . '</a>' : '<span class="t-nil">None</span>' ?></dd>
        <dt>Interval</dt><dd>Every <?= (int) $site['check_interval'] ?> min</dd>
        <dt>Keyword</dt><dd><?= $site['keyword'] ? e($site['keyword']) : '<span class="t-nil">None</span>' ?></dd>
      </dl>
    </section>

    <section class="panel">
      <header><h2>Activity</h2></header>
      <?php if (!$events): ?><div class="empty" style="padding:24px 20px">Nothing yet.</div><?php else: ?>
      <ul class="rows">
        <?php foreach (array_slice($events, 0, 6) as $ev): ?>
          <li style="grid-template-columns:1fr"><span class="main"><?= e($ev['message']) ?><small><?= e(date('j M, H:i', strtotime($ev['created_at']))) ?></small></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <form method="post" data-confirm="Delete <?= e($site['name']) ?> with all its checks, incidents and history? This cannot be undone.">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn small danger">Delete monitor</button>
    </form>
  </div>
</div>
