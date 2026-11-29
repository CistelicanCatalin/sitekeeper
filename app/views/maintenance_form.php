<?php $dt = fn ($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : ''; ?>
<div class="head">
  <div>
    <a class="back" href="?p=maintenance">← Maintenance</a>
    <h1><?= $m ? 'Edit maintenance' : 'Schedule maintenance' ?></h1>
  </div>
</div>
<form method="post" class="panel" style="max-width:760px">
  <?= csrf_field() ?>
  <div class="body">
    <label>What is happening
      <input type="text" name="title" value="<?= e($data['title']) ?>" maxlength="190" required autofocus placeholder="WordPress and plugin updates">
      <?php if (!empty($errors['title'])): ?><span class="field-err"><?= e($errors['title']) ?></span><?php endif; ?>
    </label>
    <fieldset>
      <label style="margin-bottom:8px">Affects</label>
      <div class="grid">
        <label class="check"><input type="radio" name="scope" value="site" <?= $data['scope'] === 'site' ? 'checked' : '' ?>><span>One site</span></label>
        <label class="check"><input type="radio" name="scope" value="client" <?= $data['scope'] === 'client' ? 'checked' : '' ?>><span>All sites of a client</span></label>
        <label class="check"><input type="radio" name="scope" value="all" <?= $data['scope'] === 'all' ? 'checked' : '' ?>><span>Every site</span></label>
      </div>
    </fieldset>
    <div class="grid">
      <label>Site
        <select name="site_id"><option value="">—</option><?php foreach ($sites as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $data['site_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <?php if (!empty($errors['site_id'])): ?><span class="field-err"><?= e($errors['site_id']) ?></span><?php endif; ?>
      </label>
      <label>Client
        <select name="client_id"><?= client_options($data['client_id'] ? (int) $data['client_id'] : null) ?></select>
        <?php if (!empty($errors['client_id'])): ?><span class="field-err"><?= e($errors['client_id']) ?></span><?php endif; ?>
      </label>
    </div>
    <div class="grid">
      <label>Starts <input type="datetime-local" name="starts_at" value="<?= e($dt($data['starts_at'])) ?>" required></label>
      <label>Ends <input type="datetime-local" name="ends_at" value="<?= e($dt($data['ends_at'])) ?>" required>
        <?php if (!empty($errors['ends_at'])): ?><span class="field-err"><?= e($errors['ends_at']) ?></span><?php endif; ?></label>
    </div>
    <label>Notes <span class="opt">· shown on the status page when public</span><textarea name="notes" maxlength="990" placeholder="Short interruptions are possible."><?= e($data['notes']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="is_public" <?= $data['is_public'] ? 'checked' : '' ?>><span>Announce on the status page</span></label>
  </div>
  <div class="form-foot"><button class="btn go"><?= $m ? 'Save' : 'Schedule' ?></button></div>
</form>
<?php if ($m): ?>
<form method="post" style="margin-top:16px" data-confirm="Remove this maintenance window?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn small danger">Remove window</button></form>
<?php endif; ?>
