<div class="head">
  <div>
    <a class="back" href="?p=incidents">← Incidents</a>
    <h1><?= e($inc['title'] ?: 'Site unreachable') ?> · <?= e($inc['site_name']) ?></h1>
    <div class="sub">
      #<?= (int) $inc['id'] ?> · started <?= when($inc['started_at'], 'j M Y H:i') ?> ·
      <?= $inc['resolved_at'] ? '<span class="t-ok">resolved after ' . e(incident_duration($inc)) . '</span>' : '<span class="t-bad">ongoing for ' . e(incident_duration($inc)) . '</span>' ?>
    </div>
  </div>
  <div class="actions">
    <?php if (!$inc['resolved_at'] && !$inc['acknowledged_at']): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ack"><button class="btn go">Acknowledge</button></form>
    <?php endif; ?>
    <?php if (!$inc['resolved_at']): ?>
      <form method="post" data-confirm="Mark this incident as resolved? The site is still being checked; if it fails again a new incident opens."><?= csrf_field() ?><input type="hidden" name="action" value="resolve"><button class="btn">Resolve</button></form>
    <?php endif; ?>
    <a class="btn" href="?p=site&id=<?= (int) $inc['site_id'] ?>">Site</a>
  </div>
</div>

<section class="panel" style="margin-bottom:20px">
  <header><h2>Checks around the incident</h2><span class="meta">2 hours before and after</span></header>
  <div class="body"><?= response_chart($checks) ?><div class="legend"><span><i></i>total</span><span><i class="ttfb"></i>first byte</span><span><i class="fail"></i>failed check</span></div></div>
</section>

<div class="cols">
  <section class="panel">
    <header><h2>Timeline</h2><span class="meta">● public on the status page</span></header>
    <ol class="timeline">
      <?php foreach ($updates as $u): ?>
        <li class="<?= e($u['kind']) ?>">
          <div class="meta"><?= e($u['kind']) ?> · <?= when($u['created_at'], 'j M H:i') ?><?= $u['is_public'] ? '<span class="pub">● public</span>' : '' ?></div>
          <div><?= nl2br(e($u['message'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ol>
    <form method="post" class="body" style="border-top:1px solid var(--line)">
      <?= csrf_field() ?><input type="hidden" name="action" value="update">
      <label>Add an update <textarea name="message" required placeholder="Host confirmed a network issue, ETA 30 minutes."></textarea></label>
      <label class="check"><input type="checkbox" name="is_public"><span>Show on the public status page</span></label>
      <button class="btn small">Post update</button>
    </form>
  </section>

  <form method="post" class="panel">
    <?= csrf_field() ?><input type="hidden" name="action" value="details">
    <header><h2>Details</h2></header>
    <div class="body">
      <label>Public title <input type="text" name="title" value="<?= e($inc['title']) ?>" maxlength="190"></label>
      <label>Root cause <span class="opt">· private, also listed in the monthly report</span>
        <textarea name="root_cause" placeholder="PHP memory limit reached after a plugin update."><?= e($inc['root_cause']) ?></textarea></label>
      <label class="check"><input type="checkbox" name="is_public" <?= $inc['is_public'] ? 'checked' : '' ?>><span>Listed on the status page</span></label>
      <dl class="kv" style="margin:6px -16px 0;border-top:1px solid var(--line)">
        <dt>Cause</dt><dd><?= e($inc['cause']) ?></dd>
        <dt>Acknowledged</dt><dd><?= $inc['acknowledged_at'] ? when($inc['acknowledged_at']) : '<span class="t-nil">no</span>' ?></dd>
      </dl>
    </div>
    <div class="form-foot"><button class="btn">Save details</button></div>
  </form>
</div>
