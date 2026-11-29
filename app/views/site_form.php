<?php $tld = $data['url'] ? substr(registrable_domain(host_of($data['url'])), strrpos(registrable_domain(host_of($data['url'])), '.') + 1) : ''; ?>
<div class="head">
  <div>
    <a class="back" href="<?= $site ? '?p=site&id=' . (int) $site['id'] : '?p=overview' ?>">← Back</a>
    <h1><?= $site ? 'Edit ' . e($site['name']) : 'Add a site' ?></h1>
  </div>
</div>
<form method="post" class="panel" style="max-width:760px">
  <?= csrf_field() ?>
  <div class="body">
    <label>Address
      <input type="text" name="url" class="mono" value="<?= e($data['url']) ?>" placeholder="https://example.com" required autofocus>
      <?php if (!empty($errors['url'])): ?><span class="field-err"><?= e($errors['url']) ?></span><?php endif; ?>
    </label>
    <div class="grid">
      <label>Name <span class="opt">· defaults to the domain</span>
        <input type="text" name="name" value="<?= e($data['name']) ?>" maxlength="120" placeholder="Client shop">
      </label>
      <label>Client
        <select name="client_id"><?= client_options($data['client_id'] ? (int) $data['client_id'] : null) ?></select>
      </label>
    </div>
    <div class="grid">
      <label>Check every
        <select name="check_interval">
          <?php foreach ([1 => '1 minute', 2 => '2 minutes', 5 => '5 minutes', 10 => '10 minutes', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour'] as $m => $label): ?>
            <option value="<?= $m ?>" <?= (int) $data['check_interval'] === $m ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Must contain <span class="opt">· optional</span>
        <input type="text" name="keyword" value="<?= e($data['keyword'] ?? '') ?>" maxlength="190" placeholder="Add to cart">
      </label>
    </div>
    <p class="help">With "must contain", a page that loads but shows an error or a blank theme still counts as down.</p>
    <label id="domain">Domain expiry <span class="opt">· only for registries that do not publish it, like .ro</span>
      <input type="date" name="domain_expires" value="<?= !empty($data['domain_manual']) && $data['domain_expires_at'] ? e(substr($data['domain_expires_at'], 0, 10)) : '' ?>">
    </label>
    <p class="help">Leave empty and SiteKeeper looks the date up itself (RDAP). <?= $tld === 'ro' ? 'For .ro, the registry does not share it: copy it from your registrar.' : '' ?></p>
    <label class="check"><input type="checkbox" name="active" <?= $data['active'] ? 'checked' : '' ?>><span>Monitoring on<small>Paused sites keep their history but are not checked.</small></span></label>
  </div>
  <div class="form-foot">
    <button class="btn go"><?= $site ? 'Save' : 'Add and check now' ?></button>
    <span class="t-nil" style="font-size:12px">SSL, domain and WordPress are checked automatically.</span>
  </div>
</form>
