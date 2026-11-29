<?php
/** @var string $title */
/** @var string $content */
/** @var ?array $user */
$appName = sk_config('app_name') ?: 'SiteKeeper';
$page = $_GET['p'] ?? 'overview';
$flash = session_status() === PHP_SESSION_ACTIVE ? flash() : null;
if (!empty($user)) {
    $openIncidents = (int) q_val('SELECT COUNT(*) FROM incidents WHERE resolved_at IS NULL');
    $activeMaint = (int) q_val('SELECT COUNT(*) FROM maintenance WHERE starts_at <= NOW() AND ends_at > NOW()');
    $cronLast = setting('cron_last_run');
    $cronOk = $cronLast && strtotime($cronLast) > time() - 300;
}
$nav = [
    'overview' => 'Monitors', 'clients' => 'Clients', 'incidents' => 'Incidents',
    'maintenance' => 'Maintenance', 'events' => 'Activity', 'settings' => 'Settings',
];
$section = match ($page) {
    'site', 'site-form', 'dashboard' => 'overview',
    'client', 'client-form' => 'clients',
    'incident' => 'incidents',
    'maintenance-form' => 'maintenance',
    default => $page,
};
$logo = '<span class="dot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h4l2.5-6 4 12 3-9 2 3H22"/></svg></span>';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e($appName) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= e(SK_VERSION) ?>">
<link rel="icon" href="assets/favicon.svg">
<script src="assets/app.js?v=<?= e(SK_VERSION) ?>" defer></script>
</head>
<body class="<?= empty($user) ? 'bare' : 'console' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if (!empty($user)): ?>
<aside class="rail">
  <a class="mark" href="?p=overview"><?= $logo ?><span><?= e($appName) ?></span></a>
  <nav aria-label="Main">
    <?php foreach ($nav as $key => $label): ?>
      <a href="?p=<?= $key ?>" class="<?= $section === $key ? 'on' : '' ?>"<?= $section === $key ? ' aria-current="page"' : '' ?>>
        <?= icon($key) ?><span><?= e($label) ?></span>
        <?php if ($key === 'incidents' && $openIncidents): ?><em><?= $openIncidents ?></em><?php endif; ?>
        <?php if ($key === 'maintenance' && $activeMaint): ?><em class="live">now</em><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="rail-foot">
    <div class="heartbeat <?= $cronOk ? 'ok' : 'stale' ?>" title="Last run: <?= e($cronLast ?? 'never') ?>">
      <i></i><?= $cronOk ? 'Checks are running' : 'Checks are not running' ?>
    </div>
    <div class="who"><?= e($user['email']) ?></div>
    <form method="post" action="?p=logout"><?= csrf_field() ?><button class="linkish">Log out</button></form>
  </div>
</aside>
<?php endif; ?>
<main id="main" class="<?= empty($user) ? 'solo' : 'deck' ?>">
  <?php if ($flash): ?><div class="flash f-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
  <?= $content ?>
</main>
</body>
</html>
