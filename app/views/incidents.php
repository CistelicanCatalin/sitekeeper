<div class="head">
  <div>
    <h1>Incidents</h1>
    <div class="sub">Opened automatically after two failed checks in a row, closed when the site answers again.</div>
  </div>
</div>

<section class="panel <?= $open ? 'alert' : '' ?>" style="margin-bottom:20px">
  <header><h2>Open</h2><span class="meta"><?= count($open) ?></span></header>
  <?php if (!$open): ?>
    <div class="empty">No open incidents. Every monitored site is answering.</div>
  <?php else: ?>
    <ul class="rows">
      <?php foreach ($open as $inc): ?>
        <li>
          <span class="k down"><?= $inc['acknowledged_at'] ? 'ack' : 'open' ?></span>
          <span class="main"><a href="?p=incident&id=<?= (int) $inc['id'] ?>"><?= e($inc['site_name']) ?></a><small><?= e($inc['cause']) ?></small></span>
          <span class="when num t-bad"><?= e(incident_duration($inc)) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="panel">
  <header><h2>History</h2><span class="meta">last 100</span></header>
  <?php if (!$past): ?>
    <div class="empty">No incidents yet.</div>
  <?php else: ?>
  <div class="board-wrap">
  <table class="table">
    <thead><tr><th>#</th><th>Site</th><th>Cause</th><th>Started</th><th class="r">Duration</th><th>Notes</th></tr></thead>
    <tbody>
    <?php foreach ($past as $inc): ?>
      <tr>
        <td class="num t-nil"><a href="?p=incident&id=<?= (int) $inc['id'] ?>">#<?= (int) $inc['id'] ?></a></td>
        <td><a href="?p=incident&id=<?= (int) $inc['id'] ?>"><b><?= e($inc['site_name']) ?></b></a></td>
        <td style="color:var(--text-2)"><?= e($inc['cause']) ?></td>
        <td class="num"><?= when($inc['started_at']) ?></td>
        <td class="r num"><?= e(incident_duration($inc)) ?></td>
        <td><?= $inc['root_cause'] ? '<span class="t-ok">✓</span>' : '<span class="t-nil">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
