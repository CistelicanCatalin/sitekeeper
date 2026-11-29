<?php
/** @var string $title */
/** @var string $content */
/** @var string $bodyClass */
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<title><?= e($title) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= e(SK_VERSION) ?>">
<link rel="icon" href="assets/favicon.svg">
<?php if (!empty($refresh)): ?><meta http-equiv="refresh" content="<?= (int) $refresh ?>"><?php endif; ?>
</head>
<body class="public <?= e($bodyClass ?? 'paper-auto') ?>">
<main class="page">
<?= $content ?>
<p class="poweredby">Monitored with <a href="https://github.com/CistelicanCatalin/sitekeeper" rel="noopener">SiteKeeper</a></p>
</main>
</body>
</html>
