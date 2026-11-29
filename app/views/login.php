<div class="gate">
  <span class="mark"><span class="dot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h4l2.5-6 4 12 3-9 2 3H22"/></svg></span><span><?= e(sk_config('app_name') ?: 'SiteKeeper') ?></span></span>
  <h1>Log in</h1>
  <p class="lead">Your sites, certificates and domains in one place.</p>
  <?php if ($error): ?><div class="flash f-bad" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="?p=login">
    <?= csrf_field() ?>
    <label>Email <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn go">Log in</button>
  </form>
</div>
