<?php $workMinutes = array_sum(array_map(fn ($w) => substr($w['done_on'], 0, 7) === date('Y-m') ? (int) $w['minutes'] : 0, $work)); ?>
<div class="head">
  <div>
    <a class="back" href="?p=clients">← Clients</a>
    <h1><?= e($client['name']) ?></h1>
    <div class="sub">
      <?= count($sites) ?> site(s)
      · report <?= $client['report_enabled'] ? '<span class="t-ok">on</span> → ' . e($client['report_email'] ?: 'no email set') : '<span class="t-nil">off</span>' ?>
      · status page <?= $client['status_enabled'] && $client['status_slug'] ? '<a href="status.php?s=' . e($client['status_slug']) . '" target="_blank" rel="noopener">/' . e($client['status_slug']) . ' ↗</a>' : '<span class="t-nil">off</span>' ?>
    </div>
  </div>
  <div class="actions">
    <a class="btn" href="?p=site-form&client=<?= (int) $client['id'] ?>">Add a site</a>
    <a class="btn" href="?p=client-form&id=<?= (int) $client['id'] ?>">Edit client</a>
  </div>
</div>

<div class="cols">
  <div class="stack">
    <section class="panel">
      <header><h2>Sites</h2><span class="meta">30-day daily uptime</span></header>
      <?php if (!$sites): ?>
        <div class="empty">No sites yet. <a href="?p=site-form&client=<?= (int) $client['id'] ?>">Add one</a> or assign an existing site from its Edit page.</div>
      <?php else: ?>
      <div class="board-wrap">
      <table class="board">
        <tbody>
        <?php foreach ($sites as $s): ?>
          <tr class="<?= $s['active'] && $s['status'] === 'down' ? 'is-down' : '' ?>">
            <td><a class="site-name" href="?p=site&id=<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a><span class="host"><?= e(host_of($s['url'])) ?></span></td>
            <td><?= led($s) ?></td>
            <td class="bars-cell"><?= day_bars($s['days'], 'slim') ?></td>
            <td class="r"><b><?= uptime_num($s['uptime30']) ?></b></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </section>

    <section class="panel" id="work">
      <header><h2>Work log</h2><span class="meta">this month: <?= e(fmt_minutes($workMinutes)) ?> · appears in the report</span></header>
      <form method="post" class="body" style="border-bottom:1px solid var(--line)">
        <?= csrf_field() ?><input type="hidden" name="action" value="work">
        <div class="grid" style="grid-template-columns: 2.4fr 1fr 1fr .7fr">
          <label>What you did <input type="text" name="description" maxlength="490" required placeholder="Updated WordPress to 6.9 and 7 plugins"></label>
          <label>Site <select name="site_id"><option value="">All / general</option><?php foreach ($sites as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
          <label>Date <input type="date" name="done_on" value="<?= date('Y-m-d') ?>"></label>
          <label>Minutes <input type="number" name="minutes" min="0" max="6000" placeholder="30"></label>
        </div>
        <button class="btn small">Log work</button>
      </form>
      <?php if (!$work): ?>
        <div class="empty">Nothing logged yet. Updates, fixes and backups you do here show up in the client's monthly report.</div>
      <?php else: ?>
        <ul class="rows">
          <?php foreach ($work as $w): ?>
            <li>
              <span class="when"><?= e(date('j M', strtotime($w['done_on']))) ?></span>
              <span class="main"><?= e($w['description']) ?><small><?= e($w['site_name'] ?? 'general') ?><?= $w['minutes'] ? ' · ' . e(fmt_minutes((int) $w['minutes'])) : '' ?></small></span>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="work-delete"><input type="hidden" name="work_id" value="<?= (int) $w['id'] ?>"><button class="linkish" aria-label="Remove entry">remove</button></form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="panel" id="reports">
      <header><h2>Reports</h2><span class="meta">sent on the 1st</span></header>
      <ul class="rows">
        <?php foreach ($months as $period => $r): $current = $period === date('Y-m'); ?>
          <li>
            <span class="when num"><?= e(date('M Y', strtotime($period . '-01'))) ?></span>
            <span class="main">
              <a href="report.php?c=<?= (int) $client['id'] ?>&amp;m=<?= e($period) ?>" target="_blank" rel="noopener">View<?= $current ? ' so far' : '' ?> ↗</a>
              <small><?= $r && $r['sent_at'] ? 'sent ' . e(date('j M', strtotime($r['sent_at']))) . ' to ' . e($r['sent_to']) : ($current ? 'month in progress' : 'not sent') ?></small>
            </span>
            <?php if (!$current): ?>
              <form method="post" data-confirm="Email the <?= e(date('F Y', strtotime($period . '-01'))) ?> report to <?= e($client['report_email'] ?: 'nobody (no email set)') ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="send-report"><input type="hidden" name="period" value="<?= e($period) ?>"><button class="btn small"><?= $r && $r['sent_at'] ? 'Resend' : 'Send' ?></button></form>
            <?php else: ?><span></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="panel">
      <header><h2>Recent incidents</h2></header>
      <?php if (!$incidents): ?><div class="empty">None. Good.</div><?php else: ?>
      <ul class="rows">
        <?php foreach ($incidents as $inc): ?>
          <li><span class="k <?= $inc['resolved_at'] ? 'resolved' : 'down' ?>"><?= $inc['resolved_at'] ? 'closed' : 'open' ?></span><span class="main"><a href="?p=incident&id=<?= (int) $inc['id'] ?>"><?= e($inc['site_name']) ?></a><small><?= e(incident_duration($inc)) ?></small></span><span class="when"><?= when($inc['started_at'], 'j M') ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <?php if ($client['notes']): ?>
    <section class="panel"><header><h2>Notes</h2><span class="meta">private</span></header><div class="body" style="white-space:pre-wrap;color:var(--text-2)"><?= e($client['notes']) ?></div></section>
    <?php endif; ?>
  </div>
</div>
