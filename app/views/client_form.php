<div class="head">
  <div>
    <a class="back" href="<?= $client ? '?p=client&id=' . (int) $client['id'] : '?p=clients' ?>">← Back</a>
    <h1><?= $client ? 'Edit ' . e($client['name']) : 'New client' ?></h1>
  </div>
</div>
<form method="post" class="panel" style="max-width:760px">
  <?= csrf_field() ?>
  <div class="body">
    <div class="grid">
      <label>Client name
        <input type="text" name="name" value="<?= e($data['name']) ?>" maxlength="120" required autofocus placeholder="Bistro Verde SRL">
        <?php if (!empty($errors['name'])): ?><span class="field-err"><?= e($errors['name']) ?></span><?php endif; ?>
      </label>
      <label>Contact person <span class="opt">· used in the report greeting</span>
        <input type="text" name="contact_name" value="<?= e($data['contact_name']) ?>" maxlength="120" placeholder="Andreea">
      </label>
    </div>

    <h2 style="margin:10px 0 12px">Monthly report</h2>
    <label class="check"><input type="checkbox" name="report_enabled" <?= $data['report_enabled'] ? 'checked' : '' ?>><span>Send a report every month<small>On the 1st, the client gets an email with last month's uptime, incidents, maintenance and the work you logged, plus a link to the full report.</small></span></label>
    <label>Send reports to <span class="opt">· several addresses separated by commas</span>
      <input type="text" name="report_email" class="mono" value="<?= e($data['report_email']) ?>" placeholder="owner@client.ro, it@client.ro">
      <?php if (!empty($errors['report_email'])): ?><span class="field-err"><?= e($errors['report_email']) ?></span><?php endif; ?>
    </label>

    <h2 style="margin:10px 0 12px">Public status page</h2>
    <label class="check"><input type="checkbox" name="status_enabled" <?= $data['status_enabled'] ? 'checked' : '' ?>><span>Publish a status page<small>Anyone with the link sees the client's sites, current incidents and planned maintenance. No login, no internal notes.</small></span></label>
    <div class="grid">
      <label>Page address
        <input type="text" name="status_slug" class="mono" value="<?= e($data['status_slug']) ?>" maxlength="80" placeholder="bistro-verde">
        <?php if (!empty($errors['status_slug'])): ?><span class="field-err"><?= e($errors['status_slug']) ?></span><?php endif; ?>
      </label>
      <label>Page title <span class="opt">· optional</span>
        <input type="text" name="status_title" value="<?= e($data['status_title']) ?>" maxlength="120" placeholder="Bistro Verde · service status">
      </label>
    </div>

    <label>Internal notes <span class="opt">· never shown to the client</span>
      <textarea name="notes" placeholder="Hosting at …, contract renews in March …"><?= e($data['notes']) ?></textarea>
    </label>
  </div>
  <div class="form-foot"><button class="btn go">Save client</button></div>
</form>
<?php if ($client): ?>
<form method="post" style="margin-top:16px" data-confirm="Delete <?= e($client['name']) ?>? Its sites stay, without a client. Reports and work log entries are deleted.">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn small danger">Delete client</button>
</form>
<?php endif; ?>
