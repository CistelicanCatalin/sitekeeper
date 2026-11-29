<?php
$cronCmd = '* * * * * php ' . SK_ROOT . '/cron.php';
$cronKey = (string) sk_config('cron_key');
$cronOk = $cronLast && strtotime($cronLast) > time() - 300;
?>
<div class="head"><div><h1>Settings</h1><div class="sub">Alert channels, thresholds and your account.</div></div></div>

<?php if ($tests): ?>
  <section class="panel" style="margin-bottom:20px">
    <header><h2>Test alert</h2></header>
    <ul class="rows">
      <?php foreach ($tests as $channel => $result): ?>
        <li><span class="k <?= $result === true ? 'up' : 'down' ?>"><?= e($channel) ?></span><span class="main"><?= $result === true ? 'Delivered.' : e($result) ?></span><span></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<div class="cols">
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <section class="panel">
      <header><h2>Email</h2><span class="meta">alerts to you · reports to clients</span></header>
      <div class="body">
        <div class="grid">
          <label>Send alerts to <input type="email" name="email_to" value="<?= e($v['email_to']) ?>" placeholder="you@example.com"></label>
          <label>Send from <input type="email" name="email_from" value="<?= e($v['email_from']) ?>" placeholder="monitor@yourdomain.com"></label>
        </div>
        <p class="help">Without SMTP, mail goes through PHP's mail(), which often ends up in spam. Use the SMTP account of a real mailbox.</p>
        <div class="grid" style="grid-template-columns:2fr 1fr 1.3fr">
          <label>SMTP host <input type="text" name="smtp_host" class="mono" value="<?= e($v['smtp_host']) ?>" placeholder="smtp.yourdomain.com"></label>
          <label>Port <input type="number" name="smtp_port" class="mono" value="<?= e($v['smtp_port']) ?>" placeholder="587"></label>
          <label>Security <select name="smtp_secure">
            <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None'] as $k => $label): ?>
              <option value="<?= $k ?>" <?= ($v['smtp_secure'] ?: 'tls') === $k ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?></select></label>
        </div>
        <div class="grid">
          <label>SMTP user <input type="text" name="smtp_user" value="<?= e($v['smtp_user']) ?>" autocomplete="off"></label>
          <label>SMTP password <input type="password" name="smtp_password" placeholder="<?= $hasSmtpPassword ? 'saved' : '' ?>" autocomplete="new-password"></label>
        </div>
        <?php if ($hasSmtpPassword): ?><label class="check"><input type="checkbox" name="smtp_password_clear"><span>Forget the saved SMTP password</span></label><?php endif; ?>
      </div>
    </section>

    <section class="panel">
      <header><h2>Telegram and webhook</h2></header>
      <div class="body">
        <div class="grid">
          <label>Telegram bot token <input type="text" name="telegram_token" class="mono" value="<?= e($v['telegram_token']) ?>" autocomplete="off"></label>
          <label>Chat ID <input type="text" name="telegram_chat_id" class="mono" value="<?= e($v['telegram_chat_id']) ?>"></label>
        </div>
        <p class="help">See the README for how to create a Telegram bot and find your chat ID.</p>
        <label>Webhook URL <span class="opt">· every alert is sent as JSON (Slack, Discord, n8n…)</span>
          <input type="url" name="webhook_url" class="mono" value="<?= e($v['webhook_url']) ?>" placeholder="https://hooks.example.com/…"></label>
      </div>
    </section>

    <section class="panel">
      <header><h2>Thresholds</h2></header>
      <div class="body">
        <div class="grid">
          <label>Warn before SSL expiry <span class="opt">· days</span><input type="number" min="1" max="90" name="ssl_warn_days" class="mono" value="<?= e($v['ssl_warn_days']) ?>" placeholder="14"></label>
          <label>Warn before domain expiry <span class="opt">· days</span><input type="number" min="1" max="180" name="domain_warn_days" class="mono" value="<?= e($v['domain_warn_days']) ?>" placeholder="30"></label>
          <label>Remind while down <span class="opt">· minutes, 0 = off</span><input type="number" min="0" max="1440" name="reminder_minutes" class="mono" value="<?= e($v['reminder_minutes']) ?>" placeholder="60"></label>
          <label>Keep raw checks <span class="opt">· days</span><input type="number" min="7" max="730" name="history_days" class="mono" value="<?= e($v['history_days']) ?>" placeholder="90"></label>
        </div>
        <label>Report signature <span class="opt">· last line of client report emails</span>
          <input type="text" name="report_signature" value="<?= e($v['report_signature']) ?>" maxlength="190" placeholder="Andrei · Studio Nord · 0722 000 000"></label>
      </div>
    </section>

    <section class="panel">
      <header><h2>Your password</h2></header>
      <div class="body"><label>New password <span class="opt">· leave empty to keep it</span><input type="password" name="new_password" minlength="10" autocomplete="new-password"></label></div>
      <div class="form-foot">
        <button class="btn go" name="action" value="save">Save settings</button>
        <button class="btn" name="action" value="test">Save and send a test alert</button>
      </div>
    </section>
  </form>

  <div class="stack">
    <section class="panel" id="cron">
      <header><h2>Scheduled checks</h2><span class="meta <?= $cronOk ? 't-ok' : 't-warn' ?>">last run <?= $cronLast ? e(ago($cronLast)) : 'never' ?></span></header>
      <div class="body">
        <p>Checks run each time <code>cron.php</code> is called. Schedule it every minute in your hosting panel (cPanel: Cron Jobs):</p>
        <pre><?= e($cronCmd) ?></pre>
        <?php if ($cronKey !== ''): ?>
          <p style="margin-top:14px">Or have an external scheduler open this address every minute:</p>
          <pre><?= e(base_url('cron.php?key=' . $cronKey)) ?></pre>
        <?php endif; ?>
      </div>
    </section>
    <section class="panel">
      <header><h2>About</h2></header>
      <dl class="kv">
        <dt>Version</dt><dd class="num"><?= e(SK_VERSION) ?></dd>
        <dt>PHP</dt><dd class="num"><?= e(PHP_VERSION) ?></dd>
        <dt>Database</dt><dd class="num"><?= e((string) q_val('SELECT VERSION()')) ?></dd>
        <dt>Timezone</dt><dd class="num"><?= e(date_default_timezone_get()) ?></dd>
      </dl>
    </section>
  </div>
</div>
