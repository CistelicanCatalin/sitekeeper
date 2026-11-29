<?php
$total = count($sites);
$down = array_filter($sites, fn ($s) => $s['active'] && $s['status'] === 'down');
$paused = array_filter($sites, fn ($s) => !$s['active']);
$upCount = count(array_filter($sites, fn ($s) => $s['active'] && $s['status'] === 'up'));
$cronLast = setting('cron_last_run');
$last24 = q_one('SELECT COUNT(*) n, SUM(ok) up FROM checks WHERE checked_at > NOW() - INTERVAL 24 HOUR AND in_maintenance = 0');
$uptime24 = $last24 && $last24['n'] ? 100 * $last24['up'] / $last24['n'] : null;
$groups = [];
foreach ($sites as $s) {
    $groups[$s['client_id'] ?? 0][] = $s;
}
/** Only what needs attention: no badge when everything is fine. */
$flags = function (array $s) use ($sslWarn, $domWarn, $wpLatest): string {
    $out = '';
    if (!str_starts_with(strtolower($s['url']), 'https://')) {
        $out .= '<span class="flag bad">No HTTPS</span>';
    } elseif (($d = days_until($s['ssl_expires_at'])) !== null && $d <= $sslWarn) {
        $out .= '<span class="flag ' . ($d <= 7 ? 'bad' : 'warn') . '">SSL ' . ($d < 0 ? 'expired' : "in {$d}d") . '</span>';
    } elseif ($s['ssl_error']) {
        $out .= '<span class="flag bad" title="' . e($s['ssl_error']) . '">SSL invalid</span>';
    }
    if (($d = days_until($s['domain_expires_at'])) !== null && $d <= $domWarn) {
        $out .= '<span class="flag ' . ($d <= 7 ? 'bad' : 'warn') . '">Domain ' . ($d < 0 ? 'expired' : "in {$d}d") . '</span>';
    }
    if ($s['wp_version'] && $s['wp_version'] !== 'hidden' && $wpLatest && version_compare($s['wp_version'], $wpLatest, '<')) {
        $out .= '<span class="flag warn" title="' . e($wpLatest) . ' available">WP ' . e($s['wp_version']) . '</span>';
    }
    return $out;
};
?>
<div data-live>
<div class="head">
  <div>
    <h1>Monitors</h1>
    <div class="sub"><?= $total ? ($down ? count($down) . ' down · ' : 'All up · ') . 'last check ' . e(ago($cronLast)) : 'Add the first site you look after.' ?></div>
  </div>
  <div class="actions">
    <a class="btn" href="?p=maintenance-form">Schedule maintenance</a>
    <a class="btn go" href="?p=site-form">+ New monitor</a>
  </div>
</div>

<?php if ($total && (!$cronLast || strtotime($cronLast) < time() - 600)): ?>
  <div class="flash f-warn">Checks are not running on their own yet: <?= $cronLast ? 'the last run was ' . e(ago($cronLast)) : 'the scheduled job has never run' ?>. <a href="?p=settings#cron">Set it up</a>.</div>
<?php endif; ?>

<div class="cols">
  <div class="stack">
    <?php if ($openIncidents): ?>
      <section class="panel alert">
        <header><h2><?= count($openIncidents) === 1 ? '1 site is down' : count($openIncidents) . ' sites are down' ?></h2><a class="meta" href="?p=incidents">All incidents</a></header>
        <ul class="rows">
          <?php foreach ($openIncidents as $inc): ?>
            <li>
              <span class="k down">Down</span>
              <span class="main"><a href="?p=incident&id=<?= (int) $inc['id'] ?>"><?= e($inc['site_name']) ?></a><small><?= e($inc['cause']) ?><?= $inc['acknowledged_at'] ? ' · acknowledged' : '' ?></small></span>
              <span class="when">for <?= e(incident_duration($inc)) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <section class="panel">
      <?php if (!$sites): ?>
        <div class="empty"><b>No monitors yet</b>Add a website and SiteKeeper checks it right away, then every few minutes.<br><br><a class="btn go" href="?p=site-form">+ New monitor</a></div>
      <?php else: ?>
      <div class="toolbar">
        <input type="search" placeholder="Search monitors" data-filter aria-label="Search monitors">
        <span class="hint"><?= $total ?> monitor<?= $total === 1 ? '' : 's' ?> · last 30 days</span>
      </div>
      <div class="board-wrap">
        <table class="board">
          <tbody>
          <?php foreach ($groups as $cid => $list): ?>
            <?php if (count($groups) > 1 || $cid): ?>
              <tr class="group" data-group="<?= (int) $cid ?>"><td colspan="4"><?= $cid ? '<a href="?p=client&id=' . (int) $cid . '">' . e($list[0]['client_name']) . '</a>' : 'Without a client' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($list as $s): ?>
              <tr class="<?= $s['active'] && $s['status'] === 'down' ? 'is-down' : '' ?>" data-in="<?= (int) $cid ?>" data-row="<?= e(mb_strtolower($s['name'] . ' ' . host_of($s['url']) . ' ' . ($s['client_name'] ?? ''))) ?>">
                <td style="width:30%">
                  <a class="site-name" href="?p=site&id=<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a>
                  <span class="host"><?= e(host_of($s['url'])) ?> · every <?= (int) $s['check_interval'] ?> min</span>
                </td>
                <td>
                  <?= led($s) ?>
                  <?php if ($s['active'] && in_array($s['status'], ['up', 'down'], true)): ?><span class="since">for <?= e(duration($s['status_since'])) ?></span><?php endif; ?>
                </td>
                <td class="bars-cell"><?= day_bars($s['days'], 'slim') ?></td>
                <td class="r">
                  <div style="font-weight:600"><span class="t-<?= uptime_tone($s['uptime30']) ?>"><?= e(fmt_pct($s['uptime30'])) ?></span></div>
                  <div class="flags" style="margin-top:4px"><?= $flags($s) ?: '<span class="t-nil" style="font-size:13px">' . ($s['last_response_ms'] !== null ? (int) $s['last_response_ms'] . ' ms' : '') . '</span>' ?></div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="panel">
      <header><h2>Current status</h2></header>
      <div class="body" style="padding-bottom:4px">
        <div class="big-number <?= $down ? 't-bad' : 't-ok' ?>"><?= $down ? count($down) . ' down' : 'All good' ?></div>
        <div class="t-nil" style="font-size:13px;margin-top:4px"><?= $total ?> monitor<?= $total === 1 ? '' : 's' ?> in total</div>
      </div>
      <ul class="summary">
        <li><span class="led up"><i></i>Up</span><b><?= $upCount ?></b></li>
        <li><span class="led down"><i></i>Down</span><b><?= count($down) ?></b></li>
        <li><span class="led off"><i></i>Paused</span><b><?= count($paused) ?></b></li>
      </ul>
    </section>

    <section class="panel">
      <header><h2>Last 24 hours</h2></header>
      <div class="split" style="grid-template-columns:1fr 1fr">
        <div><div class="label">Overall uptime</div><div class="value t-<?= uptime_tone($uptime24) ?>"><?= e(fmt_pct($uptime24)) ?></div></div>
        <div><div class="label">Incidents</div><div class="value"><?= (int) q_val('SELECT COUNT(*) FROM incidents WHERE started_at > NOW() - INTERVAL 24 HOUR') ?></div></div>
      </div>
      <div class="split" style="grid-template-columns:1fr 1fr;border-top:1px solid var(--line)">
        <div><div class="label">Uptime, 30 days</div><div class="value t-<?= uptime_tone($fleetUptime['pct']) ?>"><?= e(fmt_pct($fleetUptime['pct'])) ?></div></div>
        <div><div class="label">Avg response</div><div class="value"><?= $fleetUptime['ms'] !== null ? (int) $fleetUptime['ms'] . '<small class="t-nil" style="font-size:14px"> ms</small>' : '—' ?></div></div>
      </div>
    </section>

    <section class="panel <?= array_filter($maintenance, fn ($m) => strtotime($m['starts_at']) <= time()) ? 'maint' : '' ?>">
      <header><h2>Maintenance</h2><a class="meta" href="?p=maintenance-form">+ Schedule</a></header>
      <?php if (!$maintenance): ?>
        <div class="empty" style="padding:24px 20px">Nothing planned.</div>
      <?php else: ?>
        <ul class="rows">
          <?php foreach ($maintenance as $m): $live = strtotime($m['starts_at']) <= time(); ?>
            <li>
              <span class="k <?= $live ? 'maintenance' : '' ?>"><?= $live ? 'Now' : 'Next' ?></span>
              <span class="main"><a href="?p=maintenance-form&id=<?= (int) $m['id'] ?>"><?= e($m['title']) ?></a><small><?= e($m['site_name'] ?? $m['client_name'] ?? 'All sites') ?> · <?= $live ? 'until ' . e(date('H:i', strtotime($m['ends_at']))) : e(date('j M, H:i', strtotime($m['starts_at']))) ?></small></span>
              <span></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="panel">
      <header><h2>Renewals coming up</h2></header>
      <?php if (!$expiring): ?>
        <div class="empty" style="padding:24px 20px">No certificate or domain expires in the next <?= max($sslWarn, $domWarn) ?> days.</div>
      <?php else: ?>
        <ul class="rows">
          <?php foreach ($expiring as $x): $d = days_until($x['at']); ?>
            <li>
              <span class="k <?= $x['what'] === 'SSL' ? 'ssl' : 'domain' ?>"><?= e($x['what']) ?></span>
              <span class="main"><a href="?p=site&id=<?= (int) $x['id'] ?>"><?= e($x['name']) ?></a><small><?= e(date('j M Y', strtotime($x['at']))) ?></small></span>
              <span class="when <?= $d <= 7 ? 't-bad' : 't-warn' ?>"><?= $d < 0 ? 'expired' : 'in ' . $d . ' days' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>
</div>
